<?php

namespace App\Http\Traits;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SQLiteConcurrencyTrait
 *
 * Provides retry logic with exponential backoff for SQLite operations
 * to handle SQLITE_BUSY and SQLITE_LOCKED errors gracefully.
 *
 * This is especially useful when multiple tenants access the same
 * SQLite database file simultaneously.
 */
trait SQLiteConcurrencyTrait
{
    /**
     * Execute a database operation with retry logic for SQLite concurrency issues.
     *
     * @param  callable  $callback  The database operation to execute
     * @param  string  $connection  The database connection name (default: 'tenant_images')
     * @param  int  $maxRetries  Maximum number of retry attempts (default: 5)
     * @param  int  $initialDelayMs  Initial delay in milliseconds (default: 100ms)
     * @return mixed The result of the callback
     *
     * @throws \Exception if all retry attempts fail
     */
    protected function withSQLiteRetry(
        callable $callback,
        string $connection = 'tenant_images',
        int $maxRetries = 5,
        int $initialDelayMs = 100
    ) {
        $attempt = 0;
        $lastException = null;

        while ($attempt < $maxRetries) {
            try {
                return $callback();
            } catch (\Exception $e) {
                $lastException = $e;
                $errorMessage = $e->getMessage();

                // Only retry on SQLite locking errors
                $isLockError = str_contains($errorMessage, 'database is locked') ||
                               str_contains($errorMessage, 'SQLITE_BUSY') ||
                               str_contains($errorMessage, 'SQLITE_LOCKED');

                if (! $isLockError || $attempt >= ($maxRetries - 1)) {
                    throw $e;
                }

                $attempt++;
                $delayMs = $initialDelayMs * (2 ** ($attempt - 1)); // Exponential backoff
                $delayMs = min($delayMs, 5000); // Cap at 5 seconds

                Log::warning("SQLite lock detected on {$connection}, retry {$attempt}/{$maxRetries} after {$delayMs}ms", [
                    'connection' => $connection,
                    'error' => $errorMessage,
                    'attempt' => $attempt,
                    'delay_ms' => $delayMs,
                ]);

                usleep($delayMs * 1000); // Convert to microseconds
            }
        }

        throw $lastException ?? new \Exception('SQLite operation failed after retries');
    }

    /**
     * Insert a record into SQLite with retry logic.
     *
     * @param  string  $table  Table name
     * @param  array  $data  Data to insert
     * @param  string  $connection  Connection name
     * @return int The inserted ID
     */
    protected function sqliteInsert(string $table, array $data, string $connection = 'tenant_images'): int
    {
        return $this->withSQLiteRetry(function () use ($table, $data, $connection) {
            return DB::connection($connection)->table($table)->insertGetId($data);
        }, $connection);
    }

    /**
     * Select a record from SQLite with retry logic.
     *
     * @param  string  $table  Table name
     * @param  string  $column  Column to match
     * @param  mixed  $value  Value to match
     * @param  string  $connection  Connection name
     * @return object|null The first matching record
     */
    protected function sqliteSelect(string $table, string $column, $value, string $connection = 'tenant_images'): ?object
    {
        return $this->withSQLiteRetry(function () use ($table, $column, $value, $connection) {
            return DB::connection($connection)->table($table)->where($column, $value)->first();
        }, $connection);
    }

    /**
     * Delete a record from SQLite with retry logic.
     *
     * @param  string  $table  Table name
     * @param  string  $column  Column to match
     * @param  mixed  $value  Value to match
     * @param  string  $connection  Connection name
     * @return int Number of deleted rows
     */
    protected function sqliteDelete(string $table, string $column, $value, string $connection = 'tenant_images'): int
    {
        return $this->withSQLiteRetry(function () use ($table, $column, $value, $connection) {
            return DB::connection($connection)->table($table)->where($column, $value)->delete();
        }, $connection);
    }

    /**
     * Check if a record exists in SQLite with retry logic.
     *
     * @param  string  $table  Table name
     * @param  string  $column  Column to match
     * @param  mixed  $value  Value to match
     * @param  string  $connection  Connection name
     * @return bool True if exists
     */
    protected function sqliteExists(string $table, string $column, $value, string $connection = 'tenant_images'): bool
    {
        return $this->withSQLiteRetry(function () use ($table, $column, $value, $connection) {
            return DB::connection($connection)->table($table)->where($column, $value)->exists();
        }, $connection);
    }
}
