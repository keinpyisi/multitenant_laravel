<?php

namespace App\Providers;

use App\Enums\ACCESS;
use Illuminate\Support\ServiceProvider;

class TenantSessionServiceProvider extends ServiceProvider
{
    public function register()
    {
        // Nothing needed here
    }

    public function boot()
    {
        $request = request();
        $path = $request->path();
        $segments = explode('/', $path);

        if (count($segments) >= 2 && in_array($segments[0], [ACCESS::BACKEND->value, ACCESS::FRONTEND->value])) {
            $tenantSlug = $segments[1];
            if ($tenantSlug && $tenantSlug !== 'admin') {
                $safeSlug = preg_replace('/[^a-z0-9_\-]/i', '_', $tenantSlug);
                config(['session.cookie' => 'laravel_'.$safeSlug.'_session']);
            } elseif ($tenantSlug === 'admin') {
                config(['session.cookie' => 'laravel_admin_session']);
            }
        }
    }
}
