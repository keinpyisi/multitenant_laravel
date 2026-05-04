<?php

namespace App\Console\Commands\System;

use App\Http\Traits\DBTraits;
use Illuminate\Console\Command;

class QueueOne extends Command
{
    use DBTraits;

    protected $signature = 'tenants:queue-one
         {tenant : Tenant database/schema name}
         {--queue=default : Queue name}
         {--sleep=3 : Sleep seconds when idle}
         {--tries=3 : Max job attempts}
         {--backoff=5 : Backoff seconds between retries}
         {--memory=256 : Memory limit in MB}
         {--timeout=120 : Job timeout in seconds}
         {--db-driver= : Force base DB driver (pgsql|mysql)}
         {--queue-connection= : Force queue backend (redis|database)}';

    protected $description = 'Run queue:work for a single tenant in this process (tenant-aware).';

    public function handle(): int
    {
        $tenant = (string) $this->argument('tenant');
        $queue = (string) $this->option('queue');

        $sleep = (int) $this->option('sleep');
        $tries = (int) $this->option('tries');
        $backoff = (int) $this->option('backoff');
        $memory = (int) $this->option('memory');
        $timeout = (int) $this->option('timeout');

        $forcedDbDriver = $this->option('db-driver') ?: null;

        // 1) Switch tenant DB in *this* process (your DBTraits)
        $this->changeDB($tenant, $queue, $forcedDbDriver);

        // 2) Tenant DB connection name after changeDB()
        $tenantDbConn = \DB::getDefaultConnection();

        // 3) Decide queue backend from env (or override option)
        $queueBackend = $this->option('queue-connection') ?: config('queue.default'); // 'redis' or 'database'
        if (! in_array($queueBackend, ['redis', 'database'], true)) {
            $this->error("Invalid --queue-connection={$queueBackend}. Use redis|database.");

            return self::FAILURE;
        }

        /**
         * 4) IMPORTANT:
         * If queue backend is "database", make it use the tenant DB connection dynamically.
         * If queue backend is "redis", do NOT touch DB queue config.
         */
        if ($queueBackend === 'database') {
            config([
                'queue.connections.database.connection' => $tenantDbConn, // <— point jobs table to tenant DB
                'queue.connections.database.queue' => $queue,
            ]);
        } else {
            // Redis backend: queue name still matters, but DB is unrelated
            config([
                'queue.connections.redis.queue' => $queue,
            ]);
        }

        $this->info("Starting queue:work for tenant [{$tenant}]");
        $this->info("  tenant_db_connection={$tenantDbConn}");
        $this->info("  queue_backend={$queueBackend}");
        $this->info("  queue_name={$queue}");

        // (optional) quick DB preflight only if database backend
        if ($queueBackend === 'database') {
            try {
                $pending = \DB::connection($tenantDbConn)
                    ->table(config('queue.connections.database.table', 'jobs'))
                    ->where('queue', $queue)
                    ->whereNull('reserved_at')
                    ->count();
                $this->info("  pending_jobs={$pending}");
            } catch (\Throwable $e) {
                $this->warn('  preflight_failed='.$e->getMessage());
            }
        }

        // 5) Run worker on the chosen backend (positional "connection" argument)
        return $this->call('queue:work', [
            'connection' => $queueBackend, // <— redis OR database (NOT tenant db connection)
            '--queue' => $queue,
            '--sleep' => $sleep,
            '--tries' => $tries,
            '--backoff' => $backoff,
            '--memory' => $memory,
            '--timeout' => $timeout,
            '--no-interaction' => true,
        ]);
    }
}
