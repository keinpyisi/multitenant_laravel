<?php

/**
 * Tenant Frontend Authentication Route
 *
 * Provides an API endpoint for tenant-specific frontend user login.
 *
 * Base URI Prefix: /frontend/{tenant}
 * Route Name Prefix: tenant.
 *
 * Middleware:
 * - set.maitainence: Handles maintenance mode logic per tenant.
 * - set.api.tenant: Dynamically sets the tenant's database schema context.
 *
 * Controller:
 * - AuthController: Manages frontend authentication logic for tenants.
 */

use App\Enums\ACCESS;
use App\Http\Controllers\Tenant\Front\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix(ACCESS::FRONTEND->value.'/{tenant}')
    ->middleware(['set.maitainence', 'set.api.tenant', 'set.tenant', 'set.tenant.settings']) // Middleware to load tenant
    ->name('tenant.')
    ->group(function () {
        Route::post('login', [AuthController::class, 'front_api_login'])->name('front.user.login');
    });
