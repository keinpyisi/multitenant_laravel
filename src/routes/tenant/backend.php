<?php

/**
 * Tenant Backend Home Route
 *
 * Defines the route for rendering the backend home/dashboard view for a specific tenant.
 *
 * Base URI Prefix: /backend/{tenant}
 * Route Name Prefix: tenant.
 *
 * Middleware:
 * - web: Enables session state and CSRF protection.
 * - start.session: Initializes the session.
 * - basic.auth: Applies basic HTTP authentication.
 * - set.maitainence: Checks for tenant-specific maintenance mode.
 * - set.tenant: Configures the application context to the correct tenant.
 * - tenant.auth: Authenticates the tenant's user for access control.
 *
 * Controller:
 * - HomeController: Provides the index method to render the dashboard view.
 */

use App\Enums\ACCESS;
use App\Enums\DISK;
use App\Http\Controllers\Tenant\Back\AuthController;
use App\Http\Controllers\Tenant\Back\ExpenseController;
use App\Http\Controllers\Tenant\Back\HomeController;
use App\Http\Controllers\Tenant\Back\MastersController;
use App\Http\Controllers\Tenant\Back\OrderController;
use App\Http\Controllers\Tenant\Back\OrderRequestController;
use App\Http\Controllers\Tenant\Back\TenantController;
use App\Http\Controllers\Tenant\FaviconController;
use App\Http\Middleware\MeasureExecutionTime;
use App\Http\Middleware\ServerMonitorMiddleware;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get(ACCESS::BACKEND->value.'/{tenant}', function ($tenant) {
    return redirect()->route('tenant.users.login', ['tenant' => $tenant]);
})->middleware(['web', 'start.session', 'basic.auth', 'set.maitainence', 'set.tenant']);
Route::prefix(ACCESS::BACKEND->value.'/{tenant}')
    ->middleware(['web', 'basic.auth', 'set.maitainence', 'set.tenant', 'set.tenant.settings'])
    ->name('tenant.')
    ->group(function () {
        Route::get('/favicon.svg', [FaviconController::class, 'svg'])->name('favicon.svg'); // no StartSession
    });
Route::prefix(ACCESS::BACKEND->value.'/{tenant}')
    ->middleware(['web', 'start.session', 'basic.auth', 'set.maitainence', 'set.tenant', 'set.tenant.settings', 'set.locale', MeasureExecutionTime::class, ServerMonitorMiddleware::class]) // Middleware to load tenant
    ->name('tenant.')
    ->group(function () {
        // public route
        Route::get('login', [AuthController::class, 'showLoginForm'])->name('users.login');
        Route::post('login', [AuthController::class, 'login'])->name('users.check_login');
        Route::post('logout', [AuthController::class, 'logout'])->name('users.logout');
        Route::get('sso_login', [AuthController::class, 'back_sso_login'])->name('back.user.back_sso_login');
        Route::get('sso_login', [AuthController::class, 'back_sso_login'])->name('back.user.back_sso_login');

        // Language Switcher
        // Language Switcher
        Route::get('lang/{locale}', function ($tenant, $locale) {
            if (! in_array($locale, ['en', 'ja'])) {
                abort(400);
            }

            // Clear Global Tenant Config Caches (stored in global driver)
            $globalDriver = env('CACHE_STORE', env('CACHE_DRIVER', 'file'));
            try {
                Cache::store($globalDriver)->forget("tenant:{$tenant}");
                Cache::store($globalDriver)->forget("tenant:{$tenant}:translations:v1");
                Cache::store($globalDriver)->forget("tenant:{$tenant}:settings_bundle:v1");
            } catch (Throwable $e) {
                // proceed
            }

            // Clear Tenant Cache (Current Default Driver)
            try {
                Cache::flush();
            } catch (Throwable $e) {
            }

            // Explicitly Clear Tenant Cache Directory (Only if File Driver)
            if ($globalDriver !== 'redis') {
                try {
                    $disk = Storage::disk(DISK::BACKEND->value); // 'tenant'
                    $cacheDir = "{$tenant}/cache";
                    if ($disk->exists($cacheDir)) {
                        // recursive delete
                        $disk->deleteDirectory($cacheDir);
                    }
                } catch (Throwable $e) {
                    Log::warning('Failed to clear tenant cache dir: '.$e->getMessage());
                }
            }

            // Clear Views
            Artisan::call('view:clear');

            // Logout & Redirect
            Auth::guard('tenants')->logout();
            request()->session()->invalidate();
            request()->session()->regenerateToken();

            // Set locale in new session
            session(['locale' => $locale]);

            return redirect()->route('tenant.users.login', ['tenant' => $tenant]);
        })->name('lang.switch');

        // // Protected routes requiring tenant authentication
        Route::middleware(['tenant.auth'])->group(function () {
            Route::get('/home', [HomeController::class, 'index'])->name('home.index');

            Route::get('/private/{path}', [App\Http\Controllers\Admin\TenantController::class, 'private_download'])
                ->where('path', '.*')
                ->name('users.private'); // This allows slashes in the URL
            // Create a new middleware class instead of inline closure
            // Resource routes for orders
        });
    });
