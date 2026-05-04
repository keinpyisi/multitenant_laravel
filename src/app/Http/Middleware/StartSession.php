<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession as BaseStartSession;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class StartSession extends BaseStartSession
{
    public function handle($request, Closure $next)
    {
        $start = microtime(true);

        /** @var Response $response */
        $response = $next($request);

        $ms = (microtime(true) - $start) * 1000;

        // tenant slug from URL: /backend/{tenant}/...
        $segments = explode('/', trim($request->path(), '/'));
        $tenant = $segments[1] ?? null; // backend/{tenant} OR frontend/{tenant}

        // log only slow requests (avoid log spam)
        $thresholdMs = (int) config('app.measure_threshold_ms', 300); // default 300ms

        if ($ms >= $thresholdMs) {
            Log::info('Slow request', [
                'tenant' => $tenant,
                'route' => optional($request->route())->getName(),
                'path' => $request->path(),
                'method' => $request->method(),
                'status' => method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null,
                'ms' => round($ms, 2),
            ]);
        }

        // don't start sessions for API/static
        if (
            $request->is('api/*') ||
            $request->is('*/favicon.svg') ||
            $request->is('*/favicon.ico') ||
            $request->is('*/storage/*')
        ) {
            return $next($request);
        }
        // ✅ Set tenant cookie name BEFORE session starts
        $this->applyTenantSessionCookie($request);

        //    $t0 = microtime(true);

        $response = parent::handle($request, $next);

        // Log::info('MW:StartSession', [
        //   'ms' => (microtime(true) - $t0) * 1000,
        //   'path' => $request->path(),
        //   'cookie' => config('session.cookie'),
        //   'driver' => config('session.driver'),
        // ]);

        return $response;
    }

    private function applyTenantSessionCookie(Request $request): void
    {
        $segments = explode('/', trim($request->path(), '/'));

        // expected:
        // backend/{tenant}/...
        // frontend/{tenant}/...
        if (count($segments) < 2) {
            return;
        }

        $access = $segments[0] ?? null;
        $tenant = $segments[1] ?? null;

        if (! in_array($access, ['backend', 'frontend'], true)) {
            return;
        }
        if (! $tenant || $tenant === 'admin') {
            return; // admin can keep default cookie, or handle separately if you want
        }

        $safeTenant = preg_replace('/[^a-z0-9_\-]/i', '_', $tenant);

        // ✅ ONLY set cookie name (fast)
        config([
            'session.cookie' => 'laravel_'.strtolower($safeTenant).'_session',
        ]);
    }
}
