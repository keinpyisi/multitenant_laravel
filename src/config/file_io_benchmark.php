<?php

return [
    /*
    |--------------------------------------------------------------------------
    | File I/O Benchmark Logging
    |--------------------------------------------------------------------------
    |
    | Control whether file I/O operations should be benchmarked and logged.
    | Set enabled to true to track Storage and direct file operations.
    |
    */

    'enabled' => env('FILE_IO_BENCHMARK_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Performance Threshold
    |--------------------------------------------------------------------------
    |
    | Only log operations slower than this threshold (in milliseconds).
    | Set to 0 to log all operations regardless of speed.
    | Recommended: 100 for production, 0 for debugging.
    |
    */

    'threshold_ms' => (int) env('FILE_IO_BENCHMARK_THRESHOLD_MS', 0),

    /*
    |--------------------------------------------------------------------------
    | Log Level
    |--------------------------------------------------------------------------
    |
    | The log level to use for file I/O benchmark entries.
    | Options: debug, info, notice, warning, error
    |
    */

    'log_level' => env('FILE_IO_BENCHMARK_LOG_LEVEL', 'info'),
];
