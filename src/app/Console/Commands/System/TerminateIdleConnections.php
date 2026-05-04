<?php

namespace App\Console\Commands\System;

use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Class TerminateIdleConnections
 *
 * This command terminates all idle PostgreSQL connections that have been inactive for more than 5 minutes.
 * It excludes the current process and only targets connections without an active transaction.
 *
 * Usage:
 * - php artisan db:terminate-idle-connections
 */
class TerminateIdleConnections extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:terminate-idle-connections';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Terminate idle PostgreSQL connections and report how many were closed';

    /**
     * {@inheritdoc}
     */
    public function handle()
    {
        $dbName = env('DB_DATABASE', 'laravel');

        /**
         * SQL query to terminate idle PostgreSQL connections.
         * Conditions:
         * - state is 'idle'
         * - connection belongs to the current database
         * - connection is older than 5 minutes
         * - connection is not involved in a transaction
         * - does not terminate the current backend process
         */
        $terminateQuery = "
            WITH terminated AS (
                SELECT pg_terminate_backend(pid)
                FROM pg_stat_activity
                WHERE state = 'idle'
                  AND datname = ?
                  AND pid <> pg_backend_pid()
                  AND state_change < current_timestamp - INTERVAL '5 minutes'
                  AND xact_start IS NULL
            )
            SELECT count(*) FROM terminated;
        ";

        try {
            // Execute the termination query and get the count of terminated connections
            $terminatedCount = DB::connection('pgsql')->selectOne($terminateQuery, [$dbName])->count;

            $this->info("Terminated {$terminatedCount} idle connections successfully.");
            // Log::info("Terminated {$terminatedCount} idle connections successfully.");
        } catch (Exception $e) {
            $this->error('Failed to terminate idle connections: '.$e->getMessage());
            // Log the exception for further analysis
            Log::error('Failed to terminate idle connections: ', ['exception' => $e]);
        }
    }
}
