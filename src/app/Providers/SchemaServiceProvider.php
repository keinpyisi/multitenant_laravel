<?php

namespace App\Providers;

use App\Http\Traits\DBTraits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

/**
 * SchemaServiceProvider
 *
 * Ensures PostgreSQL search_path is set to include 'common' and 'public' schemas
 * when running in console (e.g., artisan commands or migrations).
 *
 * This is critical for proper multi-schema support in PostgreSQL environments.
 */
class SchemaServiceProvider extends ServiceProvider
{
    use DBTraits;

    /**
     * Register any application services.
     *
     * This method is left intentionally empty but can be used for binding schema-related services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * Sets the PostgreSQL search_path to 'common, public' when the app is running in console mode.
     * This avoids issues with migrations, seeders, or artisan tasks that assume a global schema context.
     */
    public function boot(): void
    {
        if (config('database.default') === 'pgsql') {
            try {
                if (app()->runningInConsole()) {
                    DB::connection()->getPdo(); // Safe if booted
                    $this->changeDB('common');
                }
            } catch (\Throwable $e) {
                // logger()->warning('SchemaServiceProvider failed to set search_path: ' . $e->getMessage());
            }
        }
    }
}
