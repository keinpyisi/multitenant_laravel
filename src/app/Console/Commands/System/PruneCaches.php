<?php

namespace App\Console\Commands\System;

use App\Enums\DISK;
use App\Http\Traits\UtalityTraits;
use App\Models\Base\Tenant;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Throwable;

// If you have your own DISK enum, keep it.
// use App\Enums\DISK;

class PruneCaches extends Command
{
    use UtalityTraits;

    /**
     * Usage:
     *  php artisan tenants:prune-caches
     *  php artisan tenants:prune-caches --tenant=fuji
     *  php artisan tenants:prune-caches --tenant=3
     *  php artisan tenants:prune-caches --only-tenant
     *  php artisan tenants:prune-caches --only-default
     */
    protected $signature = 'tenants:prune-caches
                          {--tenant= : Limit to a single tenant (id / domain / database)}
                          {--only-tenant : Do NOT clear default caches}
                          {--only-default : Do NOT clear tenant caches}
                          {--dry-run : Do not delete; just report}
                          {--keep-locks : Do not delete *.lock files}';

    protected $description = 'Clear default Laravel caches + prune tenant file caches (storage/tenants/{tenant}/cache).';

    public function handle(): int
    {
        $onlyTenant = (bool) $this->option('only-tenant');
        $onlyDefault = (bool) $this->option('only-default');
        $dryRun = (bool) $this->option('dry-run');
        $keepLocks = (bool) $this->option('keep-locks');

        // ------------------------------------------------------------
        // 0) Clear DEFAULT caches (once)
        // ------------------------------------------------------------
        if (! $onlyTenant) {
            $this->line("\n=======================================");
            $this->info('Clearing DEFAULT caches...');
            $this->line("=======================================\n");

            try {
                if ($dryRun) {
                    $this->warn('[dry-run] Would run: cache:clear, config:clear, route:clear, view:clear, event:clear');
                } else {
                    // Flush default cache store
                    Artisan::call('cache:clear');
                    $this->line(trim(Artisan::output()));

                    // Clear compiled caches
                    Artisan::call('config:clear');
                    $this->line(trim(Artisan::output()));

                    Artisan::call('route:clear');
                    $this->line(trim(Artisan::output()));

                    Artisan::call('view:clear');
                    $this->line(trim(Artisan::output()));

                    // Laravel 10+ supports event:clear. If your app doesn't have it, it's ok.
                    try {
                        Artisan::call('event:clear');
                        $this->line(trim(Artisan::output()));
                    } catch (Throwable $e) {
                        $this->warn('event:clear not available on this Laravel version. Skipped.');
                    }

                    $this->info('DEFAULT caches cleared.');
                }
            } catch (Throwable $e) {
                $this->error('Failed clearing DEFAULT caches: '.$e->getMessage());
                // continue; we still can attempt tenant caches
            }
        }

        if ($onlyDefault) {
            $this->info("\nDone (only-default).");

            return Command::SUCCESS;
        }

        // ------------------------------------------------------------
        // 1) Resolve tenants (all or specific)
        // ------------------------------------------------------------
        $tenantOption = $this->option('tenant');
        $tenantsQuery = Tenant::query()->select(['id', 'domain', 'database']);

        if (! empty($tenantOption)) {
            $tenantsQuery->where(function ($q) use ($tenantOption) {
                $q->orWhere('id', $tenantOption)->orWhere('domain', $tenantOption)->orWhere('database', $tenantOption);
            });
        }

        $tenants = $tenantsQuery->get();

        if ($tenants->isEmpty()) {
            $this->error('対象テナントが見つかりませんでした。');

            return Command::FAILURE;
        }

        $fs = new Filesystem;

        $bar = $this->output->createProgressBar($tenants->count());
        $bar->start();

        foreach ($tenants as $tenant) {
            $this->line("\n\n=======================================");
            $this->info("Processing tenant: {$tenant->database} (ID: {$tenant->id})");
            $this->line("=======================================\n");

            try {
                // Switch tenant DB
                $this->configureTenant($tenant->database);

                // ------------------------------------------------------------
                // 2) Build tenant cache dir under your backend disk
                // ------------------------------------------------------------
                // Use your disk (example). Replace with your actual disk config.
                // $disk = Storage::disk(DISK::BACKEND->value);
                $disk = Storage::disk(DISK::BACKEND->value); // <-- change if needed

                // Base path style:
                // If you already have helper for tenant base path, use it.
                // Here we assume: "tenants/{db}/" style.
                $cacheDir = "{$tenant->database}/cache";

                if (! $disk->exists($cacheDir)) {
                    if ($dryRun) {
                        $this->warn("[dry-run] Would create directory: {$cacheDir}");
                    } else {
                        $disk->makeDirectory($cacheDir);
                    }
                }

                $tenantCachePath = $disk->path($cacheDir);

                // Register store (optional: only needed if you also want Cache::store flush)
                config([
                    'cache.stores.tenant_file' => [
                        'driver' => 'file',
                        'path' => $tenantCachePath,
                        'lock_path' => $tenantCachePath,
                    ],
                ]);
                $prefix = $this->redisTenantPrefix($tenant->domain);
                [$deletedRedis, $batches] = $this->pruneRedisByPrefix($prefix, $dryRun);
                $this->info("Tenant {$tenant->database}: Redis deleted={$deletedRedis} (scan batches={$batches})");
                // ------------------------------------------------------------
                // 3) Delete files inside tenant cache directory
                // ------------------------------------------------------------
                $deleted = 0;
                $skipped = 0;

                if (! $fs->isDirectory($tenantCachePath)) {
                    $this->warn("Tenant cache path not found: {$tenantCachePath}");
                    $bar->advance();

                    continue;
                }

                $files = $fs->allFiles($tenantCachePath);

                if (empty($files)) {
                    $this->info("Tenant cache empty: {$tenantCachePath}");
                    $bar->advance();

                    continue;
                }

                foreach ($files as $file) {
                    $path = $file->getPathname();

                    // Optionally keep lock files
                    if ($keepLocks && str_ends_with($path, '.lock')) {
                        $skipped++;

                        continue;
                    }

                    if ($dryRun) {
                        $deleted++;

                        continue;
                    }

                    try {
                        $fs->delete($path);
                        $deleted++;
                    } catch (Throwable $e) {
                        $skipped++;
                        $this->warn("Failed deleting: {$path} ({$e->getMessage()})");
                    }
                }

                // Optional: flush tenant cache store too (it will try to delete files)
                // If you prefer “Laravel way”, uncomment:
                // if (!$dryRun) {
                //   Cache::store('tenant_file')->flush();
                // }

                $this->info("Tenant {$tenant->database}: deleted={$deleted}, skipped={$skipped}, path={$tenantCachePath}");
            } catch (Throwable $e) {
                $this->error("Error processing tenant {$tenant->database}: ".$e->getMessage());
            } finally {
                DB::purge('tenant');
            }

            $bar->advance();
        }

        $bar->finish();
        $this->info("\n\nAll tenants processed!");

        return Command::SUCCESS;
    }

    protected function redisTenantPrefix(string $tenantSlug): string
    {
        // Example final pattern:
        // laravel_cache_:tenant:fuji:
        // If your app already sets a custom prefix (REDIS_PREFIX / cache.prefix), keep it.
        $cachePrefix = (string) config('cache.prefix', 'laravel_cache');

        // Some installs already include ":" at the end; normalize lightly
        $cachePrefix = rtrim($cachePrefix, ':');

        return "{$cachePrefix}:tenant:{$tenantSlug}:";
    }

    /**
     * Delete Redis keys matching prefix using SCAN (safe for production).
     * Returns [deletedCount, scannedBatches].
     */
    protected function pruneRedisByPrefix(string $prefix, bool $dryRun = false, int $count = 1000): array
    {
        $redis = Redis::connection(); // default redis connection
        $cursor = '0';
        $deleted = 0;
        $batches = 0;

        do {
            // phpredis: scan($cursor, $pattern, $count)
            // predis: scan($cursor, ['match' => ..., 'count' => ...])
            // We'll support both by trying phpredis signature first.
            try {
                $result = $redis->scan($cursor, 'MATCH', "{$prefix}*", 'COUNT', $count);
                // phpredis returns [cursor, keys]
                [$cursor, $keys] = $result;
            } catch (Throwable $e) {
                // predis-style fallback
                $result = $redis->scan($cursor, ['match' => "{$prefix}*", 'count' => $count]);
                [$cursor, $keys] = $result;
            }

            $batches++;

            if (! empty($keys)) {
                $deleted += count($keys);
                if (! $dryRun) {
                    // DEL supports multiple keys
                    $redis->del($keys);
                }
            }
        } while ($cursor !== '0');

        return [$deleted, $batches];
    }
}
