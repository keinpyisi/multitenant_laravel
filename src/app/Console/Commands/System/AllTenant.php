<?php

namespace App\Console\Commands\System;

use App\Http\Traits\UtalityTraits;
use App\Models\Base\Tenant;
use App\Models\Tenant\Back\BatchLog;
use App\Models\Tenant\Back\RecentActivity;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Abstract base for tenant-iterating commands.
 *
 * Children MUST set their own $signature using:
 *   protected $signature = 'your:name ' . self::TENANT_OPTIONS;
 */
abstract class AllTenant extends Command
{
    use UtalityTraits;

    /**
     * Shared options appended to every tenant command.
     * NOTE: must be a constant so it can be used in a property initializer.
     */
    protected const TENANT_OPTIONS =
        '{--tenant= : Comma-separated tenant database(s) to include} '.
        '{--only=* : Repeatable list of tenant databases to include} '.
        '{--except=* : Repeatable list of tenant databases to exclude} '.
        '{--dry-run : Simulate actions; do not commit or log} '.
        '{--continue-on-error : Do not stop on tenant failure} '.
        '{--no-progress : Do not render the progress bar}';

    // Do NOT build $signature in the constructor anymore.
    // Leave __construct() out entirely (parent will handle it).

    final public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $contOnError = (bool) $this->option('continue-on-error');
        $showProgress = ! (bool) $this->option('no-progress');

        $tenants = $this->resolveTenants();

        if ($tenants->isEmpty()) {
            $this->warn('No tenants matched the selection.');

            return self::SUCCESS;
        }

        $this->beforeAll($tenants);

        $bar = $showProgress ? $this->output->createProgressBar($tenants->count()) : null;
        if ($bar) {
            $bar->start();
        }

        foreach ($tenants as $tenant) {
            try {
                $this->beforeEachTenant($tenant);

                $this->configureTenant($tenant->database);

                if ($dryRun) {
                    $this->info(PHP_EOL."[DRY-RUN] Would process tenant: {$tenant->database}");
                    $this->handleTenant($tenant);
                } else {
                    DB::beginTransaction();

                    $this->handleTenant($tenant);

                    $this->writeBatchLog($tenant, class_basename(static::class).' executed');

                    DB::commit();
                }

                $this->afterEachTenant($tenant);
            } catch (Exception $e) {
                if (! $dryRun && DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
                $this->error(PHP_EOL."Error on tenant [{$tenant->database}]: ".$e->getMessage());

                if (! $contOnError) {
                    if ($bar) {
                        $bar->finish();
                        $this->newLine();
                    }

                    return self::FAILURE;
                }
            } finally {
                DB::purge('tenant');
                if ($bar) {
                    $bar->advance();
                }
            }
        }

        if ($bar) {
            $bar->finish();
            $this->newLine();
        }
        $this->afterAll($tenants);

        $this->info('Done!');

        return self::SUCCESS;
    }

    abstract protected function handleTenant(Tenant $tenant): void;

    protected function resolveTenants()
    {
        $only = $this->normalizeListOption('only');
        $except = $this->normalizeListOption('except');
        $tenantOpt = $this->option('tenant');
        $explicit = $tenantOpt ? $this->splitCsv($tenantOpt) : [];

        $query = Tenant::query()->select(['id', 'domain', 'database']);

        if ($explicit) {
            $query->whereIn('database', $explicit);
        }
        if ($only) {
            $query->whereIn('database', $only);
        }
        if ($except) {
            $query->whereNotIn('database', $except);
        }

        return $query->orderBy('database')->get();
    }

    protected function writeBatchLog(Tenant $tenant, string $message): void
    {
        $class = static::class;
        if (str_contains($class, 'Queue') || str_contains($class, 'TestQueue')) {
            return;
        }

        try {
            // Build a compact, safe payload from this command context
            $payload = [
                'command' => $this->getName(), // e.g. tenants:queue-supervisor
                'arguments' => $this->arguments(), // positional args
                'options' => $this->options(), // flags/options
            ];

            Log::info('ALL TENANTS', $payload);

            $log = new BatchLog;
            $log->data_id = $tenant->id;
            $log->log_type = class_basename($class);
            // append payload to message (keeps schema-agnostic)
            $log->message = $message;
            $log->target_table = 'tenant';
            $log->user_id = (int) config('app.system_user_id', 1);
            $log->mark_flag = BatchLog::STATUS_UNMARKED;
            $log->del_flag = BatchLog::STATUS_ACTIVE;
            $log->save();

            $activityLabel = $this->description ?: class_basename($class);

            RecentActivity::create([
                'message' => '「実行」'.$activityLabel,
                'meta' => $payload, // store raw payload JSON here
                'user_id' => (int) config('app.system_user_id', 1),
                'type' => $class,
            ]);
        } catch (\Throwable $e) {
            Log::warning("BatchLog write failed for {$class}", [
                'tenant' => $tenant->database ?? 'unknown',
                'error' => $e->getMessage(),
                'payload' => [
                    'command' => $this->getName(),
                    'arguments' => $this->arguments(),
                    'options' => $this->options(),
                ],
            ]);
        }
    }

    protected function beforeAll($tenants): void {}

    protected function afterAll($tenants): void {}

    protected function beforeEachTenant(Tenant $tenant): void {}

    protected function afterEachTenant(Tenant $tenant): void {}

    protected function normalizeListOption(string $key): array
    {
        $vals = Arr::wrap($this->option($key));
        $parts = [];
        foreach ($vals as $v) {
            foreach ($this->splitCsv((string) $v) as $piece) {
                $parts[] = $piece;
            }
        }

        return array_values(array_unique(array_filter($parts)));
    }

    protected function splitCsv(string $csv): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $csv))));
    }
}
