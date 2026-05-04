<?php

namespace App\Console\Commands\System;

use App\Http\Traits\DBTraits;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Class TenantQueueWork
 *
 * Processes Laravel queued jobs for a specific tenant by switching the database schema at runtime.
 * Dynamically modifies the queue and DB configuration, and invokes Laravel's native `queue:work` command.
 *
 * Usage:
 * php artisan tenant:queue:work tenant_schema_name [--connection=tenant] [--queue=default] [--timeout=60] [--sleep=3] [--tries=1]
 */
class TenantQueueWork extends Command
{
    use DBTraits;

    /**
     * The console command signature.
     *
     * @var string
     */
    protected $signature = 'tenant:queue:work 
                          {schema : The schema to use for processing jobs}
                          {--queue=default : The queue to process}
                          {--timeout=60 : The number of seconds a job may run}
                          {--sleep=3 : Number of seconds to sleep when no job is available}
                          {--tries=1 : Number of times to attempt a job before logging it failed}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process queued jobs from a specific tenant schema';

    /**
     * {@inheritdoc}
     */
    public function handle()
    {
        $schema = $this->argument('schema');

        // Validate schema name
        if (empty($schema) || ! preg_match('/^[a-zA-Z0-9_]+$/', $schema)) {
            $this->error('Invalid schema name. Only alphanumeric characters and underscores allowed.');

            return 1;
        }

        $queue = $this->option('queue') ?: 'default';
        $timeout = $this->option('timeout');
        $sleep = $this->option('sleep');
        $tries = $this->option('tries');

        // Validate numeric options
        if (! is_numeric($timeout) || $timeout < 1) {
            $this->error('Timeout must be a positive integer.');

            return 1;
        }

        if (! is_numeric($sleep) || $sleep < 0) {
            $this->error('Sleep must be a non-negative integer.');

            return 1;
        }

        if (! is_numeric($tries) || $tries < 1) {
            $this->error('Tries must be a positive integer.');

            return 1;
        }

        $this->info("Starting queue worker for schema: {$schema}");

        // Change DB and queue config dynamically (queue name passed to changeDB)
        $this->changeDB($schema, $queue);

        $tenantConnection = 'tenant_'.$schema;

        try {
            $exists = DB::connection($tenantConnection)->getSchemaBuilder()->hasTable('jobs');

            if (! $exists) {
                $this->error("Jobs table not found in schema: $schema");
                Log::warning("Jobs table missing for schema: $schema");

                return;
            }
        } catch (\Exception $e) {
            $this->error("DB error checking jobs table for schema {$schema}: ".$e->getMessage());
            Log::error("DB error for schema {$schema}: ".$e->getMessage());

            return;
        }

        Log::info("Launching queue:work with tenant connection [$tenantConnection]");

        try {
            $tenantConnection = 'tenant_'.$schema;

            // existing: ensure jobs exists...
            $this->ensureFailedJobsTable($tenantConnection);
            $this->call('queue:work', [
                $tenantConnection, // connection passed as positional argument
                '--queue' => $queue,
                '--timeout' => $timeout,
                '--sleep' => $sleep,
                '--tries' => $tries,
                '--no-interaction' => true,
                '--once',
            ]);
        } finally {
            // Ensure cleanup happens regardless of success or failure
            DB::disconnect($tenantConnection);
            // Optionally reset default connection if needed
            $this->changeDB('common');
        }
    }

    private function ensureFailedJobsTable(string $tenantConnection): void
    {
        $schema = Schema::connection($tenantConnection);

        if ($schema->hasTable('failed_jobs')) {
            Schema::table('failed_jobs', function (Blueprint $table) {
                // Drop unique index on uuid
                $table->dropUnique(['uuid']);
            });

            return;
        }

        $schema->create('failed_jobs', function (Blueprint $table) {
            // Laravel default (database-uuids)
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }
}
