<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ServerMonitorMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! config('app.enable_timer')) {
            return $response;
        }
        // 1. Capture Middleware Start Time
        $middlewareStart = microtime(true);

        // 2. Process Request

        // 3. Capture Middleware End Time
        $middlewareEnd = microtime(true);

        // 4. Calculate Metrics
        // LARAVEL_START is defined in index.php when the script starts
        $laravelStart = defined('LARAVEL_START') ? LARAVEL_START : $request->server('REQUEST_TIME_FLOAT', $middlewareStart);

        // Time from server receiving request to Laravel starting middleware processing
        // This includes Composer autoload, Framework boot, Service Providers boot
        $bootLatency = ($middlewareStart - $laravelStart) * 1000;

        // Time spent in the actual application pipeline (Controller, other middleware, etc.)
        $appDuration = ($middlewareEnd - $middlewareStart) * 1000;

        // Total time from request receipt to response ready
        $totalDuration = ($middlewareEnd - $laravelStart) * 1000;

        // Memory usage
        $memory = memory_get_peak_usage(true) / 1024 / 1024; // MB

        // Tenant info
        $segments = explode('/', trim($request->path(), '/'));
        $tenant = $segments[1] ?? 'unknown';

        // 5. Log details
        Log::channel('server_monitor')->info('Server Performance Metric', [
            'timestamp' => now()->toIso8601String(),
            'method' => $request->method(),
            'uri' => $request->path(),
            'route_name' => optional($request->route())->getName(),
            'tenant' => $tenant,
            'status_code' => method_exists($response, 'getStatusCode') ? $response->getStatusCode() : 0,

            // Critical Metrics for identifying "Server Slowness" vs "App Slowness"
            'boot_latency_ms' => round($bootLatency, 2),  // High value = Server/PHP/Framework Boot issues
            'app_duration_ms' => round($appDuration, 2),  // High value = Slow Code/DB Queries
            'total_duration_ms' => round($totalDuration, 2),

            'memory_mb' => round($memory, 2),
            'client_ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return $response;
    }
}
