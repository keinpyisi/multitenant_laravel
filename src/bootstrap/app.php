<?php

/**
 * Laravel Application Bootstrap Configuration
 *
 * This file returns a fully configured Application instance.
 * It includes custom middleware, route loading patterns, exception handling,
 * and service provider registrations for multi-tenant architecture.
 *
 * Key Functionalities:
 * ---------------------
 * Routing:
 * - Web Routes:
 *   Loads routes from `routes/web.php`, plus dynamic glob imports for:
 *     - `routes/admin/*.php`
 *     - `routes/tenant/*.php`
 *     - `routes/tenant/Back/*.php`
 *     - `routes/tenant/Front/*.php`
 * - API Routes:
 *   Loads routes from `routes/api.php`, plus:
 *     - `routes/api/admin/*.php`
 *     - `routes/api/tenant/*.php`
 *     - `routes/api/tenant/Back/*.php`
 *     - `routes/api/tenant/Front/*.php`
 *   All API routes are prefixed with `/api`.
 *
 * Middleware Aliases:
 * - `start.session`: Custom session boot for frontend/backends.
 * - `basic.auth`: Basic authentication for admin/tenant routes.
 * - `set.tenant` / `set.api.tenant`:
 *     - Dynamically extracts tenant info from the request path.
 *     - Resolves DB schema, cache, log, translations, etc.
 *     - Stores the tenant as a singleton via `app()->instance('tenant', ...)`
 *       for global access (can be wrapped in a Facade).
 *     - Allows retrieval via `Tenant::get()` or `app('tenant')` anywhere.
 * - `admin.auth`: Admin authentication middleware.
 * - `tenant.auth`: Tenant authentication middleware.
 * - `set.maitainence`: Checks maintenance mode for tenant.
 * - `check.api.auth`: Verifies API token/custom logic.
 * - `tenant.broadcast`: Initializes tenant context for broadcasting (Reverb).
 *
 * Redirect Guests:
 * - Dynamically redirects unauthenticated users to:
 *     `/backend/{tenant}/login` or `/frontend/{tenant}/login`
 *
 * API Middleware Stack:
 * - Adds Sanctum for token-based API authentication.
 * - Throttle protection for API routes.
 * - Route-model binding substitution.
 *
 * Service Providers:
 * - Custom:
 *     - `App\Providers\SchemaServiceProvider`: Likely provides multi-tenant schema logic.
 * - Package:
 *     - `Spatie\Permission\PermissionServiceProvider`: Manages roles/permissions.
 *
 * @see Application
 */

use App\Enums\ACCESS;
use App\Http\Middleware\AdminAuthMiddleware;
use App\Http\Middleware\BasicAuthMiddleware;
use App\Http\Middleware\CheckApiAuth;
use App\Http\Middleware\MaintainenceMiddleware;
use App\Http\Middleware\MeasureExecutionTime;
use App\Http\Middleware\ServerMonitorMiddleware;
use App\Http\Middleware\SetApiTenantFromPath;
use App\Http\Middleware\SetLocaleMiddleware;
use App\Http\Middleware\SetTenantCustomSettings;
use App\Http\Middleware\SetTenantFromPath;
use App\Http\Middleware\StartSession;
use App\Http\Middleware\TenantBroadcastSetup;
use App\Http\Middleware\TenentAuthMiddleware;
use App\Http\Middleware\TrackUserActivity;
use App\Providers\CacheServiceProvider;
use App\Providers\QueueEventServiceProvider;
use App\Providers\SchemaServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Spatie\Health\Checks\Checks\ScheduleCheck;
use Spatie\Health\Facades\Health;
use Spatie\Permission\PermissionServiceProvider;
use Symfony\Component\ErrorHandler\Error\FatalError;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: array_merge(
            [__DIR__.'/../routes/web.php'],
            // Use native PHP glob to load wildcard routes for web/admin and web/tenants
            glob(__DIR__.'/../routes/admin/*.php'),
            glob(__DIR__.'/../routes/tenant/*.php'),
            glob(__DIR__.'/../routes/tenant/Back/*.php'),
            glob(__DIR__.'/../routes/tenant/Front/*.php'),
        ),
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        api: array_merge(
            [__DIR__.'/../routes/api.php'],
            // Manually load wildcard routes for api/admin and api/tenants
            glob(__DIR__.'/../routes/api/admin/*.php'),
            glob(__DIR__.'/../routes/api/tenant/*.php'),
            glob(__DIR__.'/../routes/api/tenant/Back/*.php'),
            glob(__DIR__.'/../routes/api/tenant/Front/*.php'),
        ),
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->preventRequestForgery(except: [
            'backend/*/logout',
        ]);

        $middleware->alias([
            'start.session' => StartSession::class, // Ensure this is the first middleware
            'basic.auth' => BasicAuthMiddleware::class,
            'set.tenant' => SetTenantFromPath::class,
            'set.api.tenant' => SetApiTenantFromPath::class,
            'admin.auth' => AdminAuthMiddleware::class,
            'tenant.auth' => TenentAuthMiddleware::class,
            'set.maitainence' => MaintainenceMiddleware::class,
            'check.api.auth' => CheckApiAuth::class,
            'tenant.broadcast' => TenantBroadcastSetup::class,
            'set.tenant.settings' => SetTenantCustomSettings::class,
            'debug.measure_time' => MeasureExecutionTime::class,
            'server.monitor' => ServerMonitorMiddleware::class,
            'set.locale' => SetLocaleMiddleware::class,
            'track.activity' => TrackUserActivity::class,
        ]);

        $middleware->append(ServerMonitorMiddleware::class);
        $middleware->append(TrackUserActivity::class);

        // Add Sanctum Middleware for API authentication
        $middleware->group('api', [
            EnsureFrontendRequestsAreStateful::class,
            'throttle:api',
            SubstituteBindings::class,
        ]);
        // Set middleware priority
        $middleware->priority([

            StartSession::class,
            SetLocaleMiddleware::class,
            SetTenantFromPath::class,
            SetApiTenantFromPath::class,
            MaintainenceMiddleware::class,
            ServerMonitorMiddleware::class,
            MeasureExecutionTime::class,
            BasicAuthMiddleware::class,
            TenentAuthMiddleware::class,
            AdminAuthMiddleware::class,
            CheckApiAuth::class,
            SetTenantCustomSettings::class,
            TenantBroadcastSetup::class,
        ]);
    })
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(function (Request $request) {
            $path = $request->path();
            $segments = explode('/', $path);
            if (count($segments) >= 2 && $segments[0] === ACCESS::BACKEND->value) {
                $tenantSlug = $segments[1];

                return "/backend/{$tenantSlug}/login";
            }

            if (count($segments) >= 2 && $segments[0] === ACCESS::FRONTEND->value) {
                $tenantSlug = $segments[1];

                return "/frontend/{$tenantSlug}/login";
            }

            // Default redirect for other paths (if necessary)
            return '/'; // Or any other default route
        });
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->reportable(function (Throwable $e) {
            // Secondary guard: Explicitly log only necessary info if the exception
            // might carry huge context (like the translations array).
            // The SafeNormalizerTap should catch this globally, but this provides
            // an explicit fallback for the default Laravel reporter.
            Log::error($e);
            if ($e instanceof FatalError) {
                return; // Let fatal errors be handled by PHP/Web server
            }

            return false; // Stop further automated reporting to prevent OOM
        });
    })
    ->withProviders([
        // ... other service providers ...
        CacheServiceProvider::class,
        SchemaServiceProvider::class,
        PermissionServiceProvider::class,
        QueueEventServiceProvider::class,
    ])
    ->create();
/**
 * Register Spatie Laravel Health checks after the application is booted.
 * This ensures facades are ready and avoids early-resolution issues.
 */
$app->booted(function () {
    Health::checks([
        ScheduleCheck::new()
            ->name('Schedule Check'),
    ]);
});

return $app;
