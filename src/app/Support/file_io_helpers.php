<?php

/**
 * File I/O Helper Functions with Benchmarking
 *
 * These are drop-in replacements for PHP's native file functions
 * that automatically log to the file_io_benchmark channel
 */

use App\Support\FileIOBenchmark;

if (! function_exists('benchmark_file_get_contents')) {
    /**
     * Read entire file into a string with benchmarking
     *
     * @param  string  $filename  Path to the file
     * @param  bool  $use_include_path  Whether to search in include_path
     * @param  resource|null  $context  Context resource
     * @param  int  $offset  Starting offset
     * @param  int|null  $length  Maximum bytes to read
     * @return string|false File contents or false on failure
     */
    function benchmark_file_get_contents(
        string $filename,
        bool $use_include_path = false,
        $context = null,
        int $offset = 0,
        ?int $length = null
    ) {
        return FileIOBenchmark::wrapFileOperation(
            function () use ($filename, $use_include_path, $context, $offset, $length) {
                if ($length !== null) {
                    return file_get_contents($filename, $use_include_path, $context, $offset, $length);
                }

                return file_get_contents($filename, $use_include_path, $context, $offset);
            },
            'file_get_contents',
            $filename,
            ['size_bytes' => file_exists($filename) ? filesize($filename) : 0]
        );
    }
}

if (! function_exists('benchmark_file_put_contents')) {
    /**
     * Write data to a file with benchmarking
     *
     * @param  string  $filename  Path to the file
     * @param  mixed  $data  Data to write
     * @param  int  $flags  Optional flags
     * @param  resource|null  $context  Context resource
     * @return int|false Number of bytes written or false on failure
     */
    function benchmark_file_put_contents(
        string $filename,
        $data,
        int $flags = 0,
        $context = null
    ) {
        $dataSize = is_string($data) ? strlen($data) : 0;

        return FileIOBenchmark::wrapFileOperation(
            fn () => file_put_contents($filename, $data, $flags, $context),
            'file_put_contents',
            $filename,
            ['size_bytes' => $dataSize]
        );
    }
}

if (! function_exists('benchmark_fopen')) {
    /**
     * Open file with benchmarking wrapper
     *
     * Returns a FileIOBenchmarkHandle that wraps the file handle
     * and logs read/write operations
     *
     * @param  string  $filename  Path to the file
     * @param  string  $mode  Open mode
     * @param  bool  $use_include_path  Whether to search in include_path
     * @param  resource|null  $context  Context resource
     * @return resource|false File handle or false on failure
     */
    function benchmark_fopen(
        string $filename,
        string $mode,
        bool $use_include_path = false,
        $context = null
    ) {
        return FileIOBenchmark::wrapFileOperation(
            fn () => fopen($filename, $mode, $use_include_path, $context),
            'fopen',
            $filename,
            ['mode' => $mode]
        );
    }
}

if (! function_exists('benchmark_fread')) {
    /**
     * Read from file pointer with benchmarking
     *
     * @param  resource  $stream  File handle
     * @param  int  $length  Bytes to read
     * @return string|false Read data or false on failure
     */
    function benchmark_fread($stream, int $length)
    {
        $meta = stream_get_meta_data($stream);
        $filename = $meta['uri'] ?? 'unknown';

        return FileIOBenchmark::wrapFileOperation(
            fn () => fread($stream, $length),
            'fread',
            $filename,
            ['read_bytes' => $length]
        );
    }
}

if (! function_exists('benchmark_fwrite')) {
    /**
     * Write to file pointer with benchmarking
     *
     * @param  resource  $stream  File handle
     * @param  string  $data  Data to write
     * @param  int|null  $length  Maximum bytes to write
     * @return int|false Bytes written or false on failure
     */
    function benchmark_fwrite($stream, string $data, ?int $length = null)
    {
        $meta = stream_get_meta_data($stream);
        $filename = $meta['uri'] ?? 'unknown';

        return FileIOBenchmark::wrapFileOperation(
            fn () => $length !== null ? fwrite($stream, $data, $length) : fwrite($stream, $data),
            'fwrite',
            $filename,
            ['write_bytes' => $length ?? strlen($data)]
        );
    }
}
