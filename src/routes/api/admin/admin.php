<?php

/**
 * Admin JSON API Routes
 *
 * These routes provide JSON-based API endpoints for admin-level operations,
 * including user management, maintenance control, and tenant user handling.
 *
 * Route Prefix: /backend/admin
 * Route Name Prefix: admin.api.
 * Middleware:
 *  - basic.auth: Basic HTTP auth protection
 *  - set.maitainence: Middleware to detect or enforce maintenance state
 *  - set.api.tenant: Middleware to set tenant context for API
 *  - admin.auth: Ensures the user is an authenticated admin
 */
use App\Enums\ACCESS;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\HealthGraphController;
use App\Http\Controllers\Admin\Json\AdminLogsJson;
use App\Http\Controllers\Admin\Json\FileManagerJson;
use App\Http\Controllers\Admin\Json\MaintainenceJson;
use App\Http\Controllers\Admin\Json\TenantLogsJson;
use App\Http\Controllers\Admin\Json\UserJson;
use App\Http\Controllers\Admin\Json\UserTenentJson;
use Illuminate\Support\Facades\Route;

Route::prefix(ACCESS::BACKEND->value.'/admin')
    ->name('admin.api.')
    ->middleware(['set.maitainence', 'set.api.tenant'])
    ->group(function () {
        Route::post('login', [AuthController::class, 'admin_api_login'])->name('admin.user.login');

        Route::middleware(['admin.auth'])->group(function () {
            // ---------------- Users ----------------
            Route::controller(UserJson::class)->group(function () {
                Route::get('user', 'get_all')->name('users.all');
                Route::post('users', 'store')->name('users.store');
                Route::put('users/{id}/update', 'update')->where('id', '[0-9]+')->name('users.update');
                Route::delete('users', 'destroy')->name('users.destroy');
                Route::get('users/{id}', 'get_one')->where('id', '[0-9]+')->name('users.show');
            });

            Route::controller(HealthGraphController::class)->group(function () {
                Route::get('/graphs/series', 'series')->name('health.graphs.series');
            });

            // ---------------- Maintenance ----------------
            Route::controller(MaintainenceJson::class)->group(function () {
                Route::get('maitenance', 'get_all')->name('maitenance.all');
                Route::get('maitenances/{id}', 'get_one')->name('maitenance.show');
                Route::put('maitenances/{tenant}/update', 'update')->name('maitenance.update');
            });

            // ---------------- Tenant Users ----------------
            Route::controller(UserTenentJson::class)->group(function () {
                Route::get('tenent_user', 'get_all')->name('tenent_user.all');
                Route::post('tenent_users', 'store')->name('tenent_user.store');
                Route::put('tenent_users/{id}/update', 'update')->where('id', '[0-9]+')->name('tenent_user.update');
                Route::delete('tenent_users', 'destroy')->name('tenent_user.destroy');
                Route::get('tenent_users/{id}', 'get_one')->where('id', '[0-9]+')->name('tenent_user.show');

                // Extra action
                Route::post('roles-permissions/reset', 'reset')->name('tenent_user.roles.reset');
            });

            Route::controller(TenantLogsJson::class)->group(function () {
                Route::get('/logs', 'index'); // ?tenant=slug
                Route::get('/logs/{file}', 'show'); // ?tenant=slug&page&per_page&grep
                Route::get('/logs/{file}/download', 'download'); // ?tenant=slug
            });

            Route::prefix('system')
                ->controller(AdminLogsJson::class)
                ->group(function () {
                    Route::get('/logs', 'index')->name('logs.index'); // list files
                    Route::get('/logs/{file}', 'show')->name('logs.show'); // read ?page&per_page&grep
                    Route::get('/logs/{file}/download', 'download')->name('logs.download'); // download ?grep
                });
            Route::prefix('filemanager')
                ->controller(FileManagerJson::class)
                ->group(function () {
                    Route::get('/', 'index')->name('filemanager.index');

                    // Stream file inline (for preview like images, PDF)
                    Route::get('/raw', 'raw')->name('filemanager.raw');

                    // Force download
                    Route::get('/download', 'download')->name('filemanager.download');

                    // Read text content
                    Route::get('/read', 'read')->name('filemanager.read');

                    Route::post('/mkdir', 'mkdir')->name('filemanager.mkdir'); // dir, name
                    Route::post('/upload', 'upload')->name('filemanager.upload'); // dir, file
                    Route::put('/rename', 'rename')->name('filemanager.rename'); // path, name
                    Route::put('/move', 'move')->name('filemanager.move'); // src, destDir
                    Route::delete('/delete', 'delete')->name('filemanager.delete'); // path

                    Route::get('/excel', 'excel')->name('filemanager.excel');
                });
        });
    });
