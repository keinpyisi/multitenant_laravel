<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class FileIOBenchmark
{
    /**
     * Check if file I/O benchmarking is enabled
     */
    public static function isEnabled(): bool
    {
        return (bool) config('file_io_benchmark.enabled', false);
    }

    /**
     * Get the threshold in milliseconds - only log operations slower than this
     */
    public static function getThreshold(): int
    {
        return (int) config('file_io_benchmark.threshold_ms', 0);
    }

    /**
     * Log a file I/O operation with timing information
     *
     * @param  string  $operation  Operation type (read, write, delete, exists, etc.)
     * @param  string  $path  File path
     * @param  float  $durationMs  Duration in milliseconds
     * @param  array  $context  Additional context (file_size, disk, etc.)
     */
    public static function logOperation(string $operation, string $path, float $durationMs, array $context = []): void
    {
        if (! self::isEnabled()) {
            return;
        }

        $threshold = self::getThreshold();
        if ($threshold > 0 && $durationMs < $threshold) {
            return;
        }

        $logData = array_merge([
            'operation' => $operation,
            'path' => $path,
            'duration_ms' => round($durationMs, 2),
            'tenant' => current_tenant() ?? 'no_tenant',
        ], $context);

        try {
            // Use logger() helper with channel specification
            logger()->channel('file_io_benchmark')->info('File I/O operation', $logData);
        } catch (\Throwable $e) {
            // Silently fail to avoid breaking the application
            // But log to default channel for debugging
            logger()->error('FileIOBenchmark logging failed', [
                'error' => $e->getMessage(),
                'operation' => $operation,
                'path' => $path,
            ]);
        }
    }

    /**
     * Wrap a Storage operation with benchmarking
     *
     * @param  callable  $callback  The Storage operation to execute
     * @param  string  $operation  Operation name
     * @param  string  $path  File path
     * @param  array  $context  Additional context
     * @return mixed The result of the callback
     */
    public static function wrapStorageOperation(callable $callback, string $operation, string $path, array $context = [])
    {
        if (! self::isEnabled()) {
            return $callback();
        }

        $start = microtime(true);
        $result = $callback();
        $duration = (microtime(true) - $start) * 1000;

        self::logOperation($operation, $path, $duration, array_merge([
            'type' => 'storage',
        ], $context));

        return $result;
    }

    /**
     * Wrap a direct file operation with benchmarking
     *
     * @param  callable  $callback  The file operation to execute
     * @param  string  $operation  Operation name
     * @param  string  $path  File path
     * @param  array  $context  Additional context
     * @return mixed The result of the callback
     */
    public static function wrapFileOperation(callable $callback, string $operation, string $path, array $context = [])
    {
        if (! self::isEnabled()) {
            return $callback();
        }

        $start = microtime(true);
        $result = $callback();
        $duration = (microtime(true) - $start) * 1000;

        self::logOperation($operation, $path, $duration, array_merge([
            'type' => 'direct_file_io',
        ], $context));

        return $result;
    }

    /**
     * Benchmark a Storage read operation (get, read, etc.)
     *
     * @param  string  $disk  Disk name
     * @param  string  $path  File path
     * @return string|null File contents
     */
    public static function benchmarkStorageRead(string $disk, string $path): ?string
    {
        return self::wrapStorageOperation(
            fn () => Storage::disk($disk)->get($path),
            'storage_get',
            $path,
            ['disk' => $disk]
        );
    }

    /**
     * Benchmark a Storage write operation (put, write, etc.)
     *
     * @param  string  $disk  Disk name
     * @param  string  $path  File path
     * @param  string  $contents  File contents
     * @return bool Success status
     */
    public static function benchmarkStorageWrite(string $disk, string $path, string $contents): bool
    {
        return self::wrapStorageOperation(
            fn () => Storage::disk($disk)->put($path, $contents),
            'storage_put',
            $path,
            [
                'disk' => $disk,
                'size_bytes' => strlen($contents),
            ]
        );
    }

    /**
     * Benchmark a Storage delete operation
     *
     * @param  string  $disk  Disk name
     * @param  string  $path  File path
     * @return bool Success status
     */
    public static function benchmarkStorageDelete(string $disk, string $path): bool
    {
        return self::wrapStorageOperation(
            fn () => Storage::disk($disk)->delete($path),
            'storage_delete',
            $path,
            ['disk' => $disk]
        );
    }

    /**
     * Benchmark a Storage exists check
     *
     * @param  string  $disk  Disk name
     * @param  string  $path  File path
     * @return bool Whether file exists
     */
    public static function benchmarkStorageExists(string $disk, string $path): bool
    {
        return self::wrapStorageOperation(
            fn () => Storage::disk($disk)->exists($path),
            'storage_exists',
            $path,
            ['disk' => $disk]
        );
    }
}
