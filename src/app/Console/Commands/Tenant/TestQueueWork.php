<?php

namespace App\Console\Commands\Tenant;

use App\Console\Commands\System\AllTenant;
use App\Http\Jobs\TenantFailingTestJob;
use App\Http\Jobs\TenantTestQueueJob;
use App\Models\Base\Tenant;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

// keep if you intentionally placed the Job here

class TestQueueWork extends AllTenant
{
    protected $signature =
        'tenants:test-queue-work'.
        self::TENANT_OPTIONS.
        ' {--queue=default : Queue name to test}'.
        ' {--connection= : Force DB driver (pgsql|mysql) (unused here; AllTenant already set the connection)}';

    protected $description = '各テナントに対して小さなテストジョブをディスパッチし、queue:work が正常に動作しているかを確認します。';

    protected function handleTenant(Tenant $tenant): void
    {
        $dbConn = DB::getDefaultConnection(); // already set by AllTenant to tenant_{db}
        $queue = (string) $this->option('queue');

        $this->line(" Dispatching test job for tenant [{$tenant->database}] → queue [{$queue}] (conn={$dbConn})");

        try {
            // Ensure a queue connection exists that points to THIS tenant DB connection
            $this->ensureQueueConnectionExists($dbConn, $queue);

            // Make this tenant queue the default for this dispatch
            // config(['queue.default' => $dbConn]);
            $tenantConnection = 'tenant_'.$tenant->database;

            // existing: ensure jobs exists...
            $this->ensureFailedJobsTable($tenantConnection);
            // Dispatch the job
            TenantTestQueueJob::dispatch($tenant->database)->onQueue($queue);
            // $this->info(" Job dispatched successfully for [{$tenant->database}]");
            TenantFailingTestJob::dispatch($tenant->database)->onQueue($queue);
        } catch (Throwable $e) {
            $this->error(" Failed to dispatch for [{$tenant->database}]: {$e->getMessage()}");
            // Do NOT purge here; AllTenant still needs the tenant connection alive for this iteration
        }
    }

    private function ensureFailedJobsTable(string $tenantConnection): void
    {
        $schema = Schema::connection($tenantConnection);

        if ($schema->hasTable('failed_jobs')) {
            return;
        }

        $schema->create('failed_jobs', function (Blueprint $table) {
            // Laravel default (database-uuids)
            $table->id();
            $table->uuid('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }

    /**
     * Create a queue connection that uses the current tenant DB connection if it doesn't already exist.
     */
    private function ensureQueueConnectionExists(string $tenantConn, string $queueName): void
    {
        $backend = env('QUEUE_CONNECTION', config('queue.default'));

        // Normalize backend
        if (! in_array($backend, ['redis', 'database'], true)) {
            $backend = 'database';
        }

        if ($backend === 'database') {
            // Database queue uses tenant DB dynamically
            config([
                'queue.connections.database.connection' => $tenantConn,
                'queue.connections.database.queue' => $queueName,
            ]);

            return;
        }

        if ($backend === 'redis') {
            // Redis queue NEVER uses tenant DB name
            config([
                'queue.connections.redis.queue' => $queueName,
                // keep redis.connection as configured in config/database.php
            ]);

            return;
        }
    }
}
