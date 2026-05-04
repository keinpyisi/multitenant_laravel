<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

class PerformanceProfiler
{
    protected static $timers = [];

    /**
     * Start a timer for a given key.
     */
    public static function start(string $key): void
    {
        if (! config('app.enable_timer') || ! config('app.debug')) {
            return;
        }
        self::$timers[$key] = microtime(true);
    }

    /**
     * Log the duration since the timer started.
     *
     * @param  string  $key  The key used in start()
     * @param  string  $message  Optional message to prepend to the log
     * @return float|null The duration in ms, or null if key not found
     */
    public static function log(string $key, string $message = ''): ?float
    {
        if (! config('app.enable_timer') || ! config('app.debug')) {
            return null;
        }

        if (! isset(self::$timers[$key])) {
            return null;
        }

        $duration = (microtime(true) - self::$timers[$key]) * 1000;
        $formattedDuration = round($duration, 2);

        $logMessage = $message ? "{$message}: {$formattedDuration}ms" : "{$key}: {$formattedDuration}ms";

        Log::channel('performance_detail_log')->debug($logMessage, [
            'key' => $key,
            'ms' => $formattedDuration,
        ]);

        return $duration;
    }

    /**
     * Clear a timer.
     */
    public static function clear(string $key): void
    {
        unset(self::$timers[$key]);
    }

    /**
     * Start a scoped profiler (RAII pattern).
     */
    public static function trace(string $key, string $message = ''): ScopeProfiler
    {
        return new ScopeProfiler($key, $message);
    }
}
