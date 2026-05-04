<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class MeasureExecutionTime
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.enable_timer') || ! config('app.debug')) {
            return $next($request);
        }
        $start = microtime(true);

        /** @var Response $response */
        $response = $next($request);

        $ms = (microtime(true) - $start) * 1000;

        // tenant slug from URL: /backend/{tenant}/...
        $segments = explode('/', trim($request->path(), '/'));
        $tenant = $segments[1] ?? null; // backend/{tenant} OR frontend/{tenant}

        // log only slow requests (avoid log spam)
        $thresholdMs = (int) config('app.measure_threshold_ms', 0); // default 300ms

        if ($ms >= $thresholdMs) {
            Log::channel('performance_log')->info('Slow request', [
                'tenant' => $tenant,
                'route' => optional($request->route())->getName(),
                'path' => $request->path(),
                'method' => $request->method(),
                'status' => method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null,
                'ms' => round($ms, 2),
            ]);
        }

        return $response;
    }
}
