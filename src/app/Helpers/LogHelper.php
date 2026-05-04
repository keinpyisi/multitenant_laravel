<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Log;

/**
 * Class LogHelper
 *
 * A utility class for enhanced logging that automatically includes
 * file name, line number, and source code context from where it's called.
 */
class LogHelper
{
    /**
     * Log an info-level message with automatic caller context.
     *
     * This method inspects the call stack to determine the file and line number
     * where the log was triggered, and appends that information to the log context.
     *
     * @param  string  $message  The log message.
     * @param  array<string, mixed>  $context  Additional context to include with the log.
     * @return void
     */
    public static function info($message, $context = [])
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        $caller = $trace[1] ?? null;

        if ($caller) {
            $file = $caller['file'] ?? 'unknown';
            $line = $caller['line'] ?? 'unknown';

            $context['_file'] = $file;
            $context['_line'] = $line;

            if (file_exists($file)) {
                $content = file($file);
                $context['_code'] = trim($content[$line - 1] ?? '');
            }
        }

        Log::info($message, $context);
    }

    // You can add similar methods for debug, warning, error, etc.
}
