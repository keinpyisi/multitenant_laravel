<?php

namespace App\Support;

use Illuminate\Contracts\Debug\ExceptionHandler as ExceptionHandlerContract;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * ExceptionHandler
 *
 * Custom implementation of Laravel's ExceptionHandler contract.
 * Logs detailed error context and returns a custom 500 error view for HTTP responses.
 */
class ExceptionHandler implements ExceptionHandlerContract
{

    /**
     * Report or log an exception.
     *
     * @param  Throwable  $e  The exception to report.
     */
    public function report(Throwable $e): void
    {
        if (! app()->hasDebugModeEnabled() && $this->backlogEnabled()) {
            try {
                $summary = '🚨 システムからのエラー: '.get_class($e);

                $description = implode("\n\n", [
                    '**Message:** '.$e->getMessage(),
                    '**File:** '.$e->getFile().' (line '.$e->getLine().')',
                    '**URL:** '.request()->fullUrl(),
                    '**Method:** '.request()->method(),
                    '**IP:** '.request()->ip(),
                    "**Stack trace:**\n```\n".substr($e->getTraceAsString(), 0, 1000)."\n```",
                ]);

              Log::error($description);
            } catch (Throwable $ex) {
                // If Backlog send fails, just log it
                Log::error('Failed sending exception to Backlog: '.$ex->getMessage());
            }
        }
        Log::error(' Exception captured', [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString(),
            'url' => request()->fullUrl(),
            'method' => request()->method(),
            'ip' => request()->ip(),
        ]);
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @param  Request  $request  The incoming request.
     * @param  Throwable  $e  The exception to render.
     */
    public function render($request, Throwable $e): Response
    {
        if (! app()->hasDebugModeEnabled()) {
            return response()->view('errors.500', [], 500);
        }

        return app(Handler::class)->render($request, $e);
    }

    /**
     * Determine if the exception should be reported.
     *
     * @param  Throwable  $e  The exception to evaluate.
     */
    public function shouldReport(Throwable $e): bool
    {
        return true;
    }

    /**
     * Render an exception to the console.
     *
     * @param  mixed  $output  The output instance to write to (e.g., Symfony ConsoleOutput).
     * @param  Throwable  $e  The exception to render.
     */
    public function renderForConsole($output, Throwable $e): void
    {
        $output->writeln((string) $e);
    }
}
