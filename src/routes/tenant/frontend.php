<?php

use App\Enums\ACCESS;
use App\Http\Controllers\Tenant\Front\AuthController;
use App\Http\Controllers\Tenant\Front\UsersController;
use Illuminate\Support\Facades\Route;

// Redirect /frontend/{tenant} to /frontend/{tenant}/login
Route::get(ACCESS::FRONTEND->value.'/{tenant}', function ($tenant) {
    return redirect()->route('tenant.front.users.login', ['tenant' => $tenant]);
})->middleware(['web', 'start.session', 'set.maitainence', 'set.tenant', 'set.tenant.settings']);

Route::prefix(ACCESS::FRONTEND->value.'/{tenant}')
    ->middleware(['web', 'start.session', 'set.maitainence', 'set.tenant', 'set.tenant.settings']) // Middleware to load tenant
    ->name('tenant.')
    ->group(function () {
        // public route
        Route::get('login', [AuthController::class, 'showLoginForm'])->name('front.users.login');
        Route::post('login', [AuthController::class, 'login'])->name('front.users.check_login');
        Route::post('logout', [AuthController::class, 'logout'])->name('front.users.logout');
        // // Protected routes requiring tenant authentication
        Route::middleware(['tenant.auth'])->group(function () {
            Route::get('users', [UsersController::class, 'datas'])->name('front.client.index');
        });
    });
