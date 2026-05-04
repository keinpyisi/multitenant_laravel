<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * CacheServiceProvider
 */
class CacheServiceProvider extends ServiceProvider /**
   * Register any application services.
   *
   * This method is left intentionally empty but can be used for binding schema-related services.
   *
   * @return void
   */
{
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
        // Caching
    }
}
