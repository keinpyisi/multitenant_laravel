<?php

namespace App\Console\Commands\System;

use App\Http\Traits\DBTraits;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

class QueueList extends Command
{
    use DBTraits;

    protected $signature = 'tenants:queue-list
        {tenant : Tenant database/schema name}
        {--queue=* : One or more queue names (default: current default queue)}
        {--limit=20 : Max rows to display per section}
        {--driver= : Force queue connection name (e.g. redis,database)}
        {--failed : Show only failed jobs}
        {--include-failed : Include failed jobs section as well}
        {--connection= : Force base DB driver for tenant (pgsql|mysql)}';

    protected $description = 'List tenant queue jobs (pending/processing) and optionally failed, using Laravel defaults only.';

    public function handle(): int
    {
        $tenant = (string) $this->argument('tenant');
        $queues = (array) $this->option('queue');
        $limit = (int) $this->option('limit');
        $forceQueueConn = $this->option('driver') ?: null; // queue connection name (e.g. "redis" or a named connection)
        $forceDbDriver = $this->option('connection') ?: null; // pgsql|mysql for tenant DB change
        $failedOnly = (bool) $this->option('failed');
        $includeFailed = (bool) $this->option('include-failed');

        // Reconfigure tenant DB/queue in this process (so DB queries hit the tenant schema)
        // If your changeDB also sets queue.default / connection, great; if not, we set below.
        $this->changeDB($tenant, $queues[0] ?? 'default', $forceDbDriver);

        // Decide which queue connection to inspect
        $queueConnection = $forceQueueConn ?: config('queue.default');
        $driver = config("queue.connections.{$queueConnection}.driver");

        if (! $driver) {
            $this->error("Queue connection [{$queueConnection}] not found in config/queue.php.");

            return self::FAILURE;
        }

        if (empty($queues)) {
            // fall back to configured queue name for the selected connection
            $defaultQueue = config("queue.connections.{$queueConnection}.queue", 'default');
            $queues = [$defaultQueue];
        }

        $this->info("Tenant: {$tenant}");
        $this->line("Queue connection: {$queueConnection} (driver: {$driver})");
        $this->line('Queues: '.implode(', ', $queues));
        $this->newLine();

        if ($failedOnly) {
            $this->renderFailed($queues, $limit);

            return self::SUCCESS;
        }

        // Pending / Processing
        if ($driver === 'database') {
            $this->renderDatabaseDriver($queues, $limit);
        } elseif ($driver === 'redis') {
            $this->renderRedisDriver($queueConnection, $queues, $limit);
        } else {
            $this->warn("Driver [{$driver}] isn’t supported by this command. Supported: database, redis.");
        }

        // Failed (optional extra section)
        if ($includeFailed) {
            $this->newLine();
            $this->renderFailed($queues, $limit);
        }

        $this->comment(
            'Note: Laravel doesn’t keep a history of completed jobs by default (they’re deleted once processed).',
        );

        return self::SUCCESS;
    }

    /* ------------------------------------------------------------------
       | Database driver (jobs table)
       |-------------------------------------------------------------------*/
    protected function renderDatabaseDriver(array $queues, int $limit): void
    {
        if (! DB::getSchemaBuilder()->hasTable('jobs')) {
            $this->warn('No jobs table found. Are you using Redis or SQS?');

            return;
        }

        foreach ($queues as $q) {
            $this->info("Queue: {$q}");

            // Pending (not reserved)
            $pending = DB::table('jobs')
                ->where('queue', $q)
                ->whereNull('reserved_at')
                ->orderByDesc('id')
                ->limit($limit)
                ->get(['id', 'queue', 'attempts', 'available_at', 'created_at']);

            $this->table(
                ['PENDING: ID', 'Attempts', 'Available At', 'Created At'],
                $pending->map(function ($j) {
                    return [$j->id, $j->attempts, $this->formatTs($j->available_at), (string) $j->created_at];
                }),
            );

            // Processing (reserved_at not null)
            $processing = DB::table('jobs')
                ->where('queue', $q)
                ->whereNotNull('reserved_at')
                ->orderByDesc('id')
                ->limit($limit)
                ->get(['id', 'queue', 'attempts', 'reserved_at', 'available_at', 'created_at']);

            $this->table(
                ['PROCESSING: ID', 'Attempts', 'Reserved At', 'Available At', 'Created At'],
                $processing->map(function ($j) {
                    return [
                        $j->id,
                        $j->attempts,
                        $this->formatTs($j->reserved_at),
                        $this->formatTs($j->available_at),
                        (string) $j->created_at,
                    ];
                }),
            );

            $this->line(
                sprintf(
                    'Totals — pending: %d, processing: %d',
                    DB::table('jobs')->where('queue', $q)->whereNull('reserved_at')->count(),
                    DB::table('jobs')->where('queue', $q)->whereNotNull('reserved_at')->count(),
                ),
            );
            $this->newLine();
        }
    }

    /* ------------------------------------------------------------------
       | Redis driver (lists/zsets)
       |-------------------------------------------------------------------*/
    protected function renderRedisDriver(string $queueConnection, array $queues, int $limit): void
    {
        // Which Redis connection name to use
        $redisConnName = config("queue.connections.{$queueConnection}.connection", 'default');
        $redis = Redis::connection($redisConnName);

        foreach ($queues as $q) {
            $this->info("Queue: {$q}");

            $pendingKey = "queues:{$q}";
            $delayedKey = "queues:{$q}:delayed"; // zset
            $reservedKey = "queues:{$q}:reserved"; // zset

            $pendingCount = $redis->llen($pendingKey);
            $delayedCount = (int) $redis->zcard($delayedKey);
            $reservedCount = (int) $redis->zcard($reservedKey);

            // Pending preview
            $pendingPreview = $redis->lrange($pendingKey, 0, max(0, $limit - 1));
            $this->table(
                ["PENDING (showing up to {$limit})", 'Job Name (displayName)', 'Attempts'],
                collect($pendingPreview)->map(function ($raw) {
                    $payload = json_decode($raw, true);

                    return [
                        (string) ($payload['uuid'] ?? '-'),
                        (string) ($payload['displayName'] ?? ($payload['job'] ?? '-')),
                        (string) ($payload['attempts'] ?? '0'),
                    ];
                }),
            );

            // Reserved (processing) preview
            $reservedPreview = $redis->zrange($reservedKey, 0, max(0, $limit - 1));
            $this->table(
                ["PROCESSING (reserved) showing up to {$limit}", 'Job Name (displayName)', 'Attempts'],
                collect($reservedPreview)->map(function ($raw) {
                    $payload = json_decode($raw, true);

                    return [
                        (string) ($payload['uuid'] ?? '-'),
                        (string) ($payload['displayName'] ?? ($payload['job'] ?? '-')),
                        (string) ($payload['attempts'] ?? '0'),
                    ];
                }),
            );

            $this->line(
                "Totals — pending: {$pendingCount}, delayed: {$delayedCount}, processing(reserved): {$reservedCount}",
            );
            $this->newLine();
        }
    }

    /* ------------------------------------------------------------------
       | Failed jobs (failed_jobs)
       |-------------------------------------------------------------------*/
    protected function renderFailed(array $queues, int $limit): void
    {
        if (! DB::getSchemaBuilder()->hasTable('failed_jobs')) {
            $this->warn('No failed_jobs table found.');

            return;
        }

        $query = DB::table('failed_jobs')->orderByDesc('id');
        if (! empty($queues)) {
            $query->whereIn('queue', $queues);
        }

        $failed = $query->limit($limit)->get(['id', 'uuid', 'queue', 'exception', 'failed_at']);

        if ($failed->isEmpty()) {
            $this->info(' No failed jobs.');

            return;
        }

        $this->table(
            ['FAILED: ID', 'UUID', 'Queue', 'Failed At', 'Exception (truncated)'],
            $failed->map(function ($j) {
                return [
                    $j->id,
                    (string) ($j->uuid ?? '-'),
                    $j->queue,
                    (string) $j->failed_at,
                    Str::of($j->exception ?? '')->limit(140),
                ];
            }),
        );
    }

    /* ------------------------------------------------------------------
       | Helpers
       |-------------------------------------------------------------------*/
    protected function formatTs(?int $unix): string
    {
        if (! $unix) {
            return '-';
        }
        try {
            return date('Y-m-d H:i:s', $unix);
        } catch (\Throwable $e) {
            return (string) $unix;
        }
    }
}
