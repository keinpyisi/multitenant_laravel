<?php

use App\Providers\AppServiceProvider;
use App\Providers\SchemaServiceProvider;
use App\Providers\TenantSessionServiceProvider;
use Illuminate\Support\ServiceProvider;

/**
 * Application Service Providers
 *
 * This file registers the global service providers for the Laravel application.
 * These providers are loaded on every request and can be used to bootstrap services,
 * bind interfaces, and configure system-wide behavior.
 *
 * List of Providers:
 * ------------------
 * - App\Providers\AppServiceProvider:
 *     Handles core application bootstrapping, binding services, and general configuration.
 *
 * - App\Providers\SchemaServiceProvider:
 *     Custom service provider to handle multi-tenant database schema switching and setup.
 *
 * @see ServiceProvider
 */

return [AppServiceProvider::class, SchemaServiceProvider::class, TenantSessionServiceProvider::class];
