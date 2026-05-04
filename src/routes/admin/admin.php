<?php

/**
 * Admin Routing Definitions
 *
 * This route group handles backend administration functionality,
 * including tenant management, maintenance, user authentication,
 * and user CRUD operations.
 *
 * Prefix: /backend/admin
 * Middleware: basic.auth, set.tenant, admin.auth (for protected routes)
 *
 * Routes include:
 * - Login/Logout (public)
 * - Tenants (resource CRUD)
 * - Maintenance (resource CRUD)
 * - Admin Users (index/create/edit/show)
 * - Tenant reset and private file access
 */

use App\Enums\ACCESS;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\HealthGraphController;
use App\Http\Controllers\Admin\MaitenanceController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix(ACCESS::BACKEND->value.'/admin')
    ->name('admin.')
    ->middleware(['basic.auth', 'set.tenant'])
    ->group(function () {
        // Publicly accessible login/logout routes
        Route::get('login', [AuthController::class, 'showLoginForm'])->name('users.login');
        Route::post('login', [AuthController::class, 'login'])->name('users.check_login');
        Route::post('logout', [AuthController::class, 'logout'])->name('users.logout');

        // Auth-protected group
        Route::middleware(['admin.auth'])->group(function () {
            Route::resource('tenants', TenantController::class);
            Route::resource('maitenance', MaitenanceController::class);
            Route::post('tenants/{domain}/reset', [TenantController::class, 'reset_basic'])->name('tenants.reset');
            Route::get('users', [UserController::class, 'index'])->name('users.index');
            Route::get('users/create', [UserController::class, 'create'])->name('users.create');
            Route::get('users/{id}', [UserController::class, 'show'])->name('users.show');
            Route::get('users/{id}/edit', [UserController::class, 'edit'])->name('users.edit');
            Route::get('/private/{path}', [TenantController::class, 'private_download'])
                ->where('path', '.*')
                ->name('users.private');

            Route::get('logs', [TenantController::class, 'logs'])->name('tenants.logs');

            Route::get('file-manager', [TenantController::class, 'file_manager'])->name('tenants.file_manager');
            Route::get('/graphs', [HealthGraphController::class, 'index'])->name('graphs');
        });
    });
