<?php

namespace App\Http\Traits;

use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

trait DBTraits
{
    private static array $activeConnections = [];

    /**
     * Dynamically configures and switches the database and queue connections to use a tenant-specific schema or database.
     *
     * Supports both PostgreSQL (with schemas) and MySQL (separate databases).
     *
     * @param  string  $database  Tenant schema name for PostgreSQL or database name for MySQL.
     * @param  string  $queue  The name of the queue to use for the tenant connection. Defaults to 'default'.
     * @param  string|null  $driver  Optionally specify the DB driver ('pgsql' or 'mysql'). If null, uses default DB connection driver.
     * @return void
     *
     * @throws Exception
     */
    public function changeDB(string $database, string $queue = 'default', ?string $driver = null)
    {
        // Skip database switching for SQLite (used in testing)
        if (config('database.default') === 'sqlite') {
            return;
        }

        $driver = $this->resolveBaseDriver($driver ?? null);
        $tenantConnectionName = 'tenant_'.$database;
        // Track this connection
        if (! in_array($tenantConnectionName, self::$activeConnections)) {
            self::$activeConnections[] = $tenantConnectionName;
        }
        // Check if connection already exists and is active
        if (config("database.connections.{$tenantConnectionName}")) {
            try {
                $pdo = DB::connection($tenantConnectionName)->getPdo();
                if ($pdo) {
                    DB::setDefaultConnection($tenantConnectionName);

                    // Log::info("Reusing existing connection: {$tenantConnectionName}");
                    return;
                }
            } catch (Exception $e) {
                // Connection exists but is stale, recreate it
                Log::error("Recreating stale connection: {$tenantConnectionName}");
                Log::error($e->getMessage());
            }
        }
        // Determine DB driver to use
        if (is_null($driver)) {
            $driver = config('database.default'); // get default connection name
            $driver = config("database.connections.{$driver}.driver");
        }

        if ($driver === 'pgsql') {
            $tenantConnectionConfig = [
                'driver' => 'pgsql',
                'host' => env('DB_HOST', '127.0.0.1'),
                'port' => env('DB_PORT', '5432'),
                'database' => env('DB_DATABASE', 'laravel'), // main DB, tenants separated by schema
                'username' => env('DB_USERNAME', 'root'),
                'password' => env('DB_PASSWORD', ''),
                'charset' => 'utf8',
                'prefix' => '',
                'prefix_indexes' => true,
                'schema' => $database, // tenant schema
                'search_path' => "{$database},common,public",
                'sslmode' => 'prefer',
            ];
        } elseif ($driver === 'mysql') {
            $tenantConnectionConfig = [
                'driver' => 'mysql',
                'host' => env('DB_HOST', '127.0.0.1'),
                'port' => env('DB_PORT', '3306'),
                'database' => $database, // tenant is separate DB
                'username' => env('DB_USERNAME', 'root'),
                'password' => env('DB_PASSWORD', ''),
                'unix_socket' => env('DB_SOCKET', ''),
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'prefix_indexes' => true,
                'strict' => true,
                'engine' => null,
            ];
        } else {
            throw new Exception("Unsupported database driver: {$driver}");
        }

        // Set tenant DB connection config
        config(["database.connections.{$tenantConnectionName}" => $tenantConnectionConfig]);

        // Purge and reconnect DB connection to apply new config
        DB::purge($tenantConnectionName);
        DB::reconnect($tenantConnectionName);

        // Set default DB connection to tenant
        DB::setDefaultConnection($tenantConnectionName);
        // Set queue default connection to tenant connection
        // Decide backend from env (redis|database)
        $backend = env('QUEUE_CONNECTION', config('queue.default'));

        // Never set queue.default to tenant connection name!
        if (! in_array($backend, ['redis', 'database'], true)) {
            $backend = 'database';
        }
        config([
            'queue.failed.database' => $tenantConnectionName,
            'queue.failed.table' => 'failed_jobs',
        ]);

        if ($backend === 'database') {
            // Make the DB queue driver use THIS tenant DB connection
            config([
                'queue.connections.database.connection' => $tenantConnectionName, // tenant_fuji
                'queue.connections.database.queue' => $queue,
            ]);
        } else {
            // Redis backend: do NOT set redis "connection" to tenant db name.
            // Optionally set queue name:
            config([
                'queue.connections.redis.queue' => $queue,
                // keep redis connection as configured (usually "default")
                // 'queue.connections.redis.connection' => 'default',
            ]);
        }
    }

    // In your middleware or at request end
    public function cleanupTenantConnection(string $database): void
    {
        $connectionName = 'tenant_'.$database;

        try {
            // Close the connection
            DB::disconnect($connectionName);

            // Remove from tracking array
            self::$activeConnections = array_filter(self::$activeConnections, fn ($conn) => $conn !== $connectionName);

            // Remove from config to prevent memory leaks
            $connections = config('database.connections');
            unset($connections[$connectionName]);
            config(['database.connections' => $connections]);

            // Clean up queue config too
            $queueConnections = config('queue.connections');
            unset($queueConnections[$connectionName]);
            config(['queue.connections' => $queueConnections]);
        } catch (Exception $e) {
            log_message("Failed to cleanup connection {$connectionName}", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function cleanupAllTenantConnections(): void
    {
        foreach (self::$activeConnections as $connectionName) {
            $database = str_replace('tenant_', '', $connectionName);
            $this->cleanupTenantConnection($database);
        }

        // Clear the tracking array
        self::$activeConnections = [];
    }

    public static function getActiveConnections(): array
    {
        return self::$activeConnections;
    }

    private function resolveBaseDriver(?string $driver): string
    {
        // If explicitly provided and valid, trust it
        if (in_array($driver, ['pgsql', 'mysql'], true)) {
            return $driver;
        }

        // 1) Try current default connection object
        $defaultConnName = config('database.default'); // e.g. 'pgsql', 'mysql', or a tenant alias
        $defaultConn = $defaultConnName ? config("database.connections.{$defaultConnName}") : null;
        $fromDefault = $defaultConn['driver'] ?? null;
        if (in_array($fromDefault, ['pgsql', 'mysql'], true)) {
            return $fromDefault;
        }

        // 2) Try env(DB_CONNECTION)
        $fromEnv = env('DB_CONNECTION');
        if (in_array($fromEnv, ['pgsql', 'mysql'], true)) {
            return $fromEnv;
        }

        // 3) Fallback to a sensible default
        return 'pgsql';
    }
}
