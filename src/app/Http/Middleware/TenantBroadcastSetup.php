<?php

namespace App\Http\Middleware;

use App\Http\Traits\DBTraits;
use App\Models\Base\Tenant;
use App\Models\Tenant\Back\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware to prepare the environment for tenant-based broadcasting.
 *
 * Responsibilities:
 * - Determine tenant from session or headers
 * - Set PostgreSQL schema search_path dynamically
 * - Configure default guard to 'tenants'
 * - Automatically log in the user based on session data if needed
 */
class TenantBroadcastSetup
{
    use DBTraits;

    /**
     * Handle an incoming request and set tenant-specific context for broadcasting.
     *
     * @param  Closure(Request): Response  $next
     * @return Response
     */
    public function handle(Request $request, Closure $next)
    {
        $tenantSlug = session('tenant_name') ?? $request->header('X-Tenant');

        if (! $tenantSlug) {
            Log::error(' No tenant slug found in session or header');
            abort(403);
        }

        // Load tenant from DB/cache
        $tenant = Cache::remember("tenant:{$tenantSlug}", now()->addDays(15), function () use ($tenantSlug) {
            return Tenant::where('domain', $tenantSlug)->first(['id', 'database', 'domain']);
        });

        if (! $tenant) {
            Log::error(' Tenant not found', ['slug' => $tenantSlug]);
            abort(403);
        }

        // Set tenant search path immediately
        $this->changeDB($tenant->database);
        // Set default guard
        config(['auth.defaults.guard' => 'tenants']);
        // Log::info(" Default guard set to tenants");

        // Restore user if not logged in
        $userId = session('tenant_user_id');
        if ($userId && ! Auth::guard('tenants')->check()) {
            $user = User::find($userId);
            if ($user) {
                Auth::guard('tenants')->login($user);
                app()->singleton('auth')->shouldUse('tenants'); // This line forces Laravel to use tenant guard globally
                // Log::info("User manually logged in", ['id' => $userId]);
            } else {
                Log::warning(' Could not find tenant user', ['id' => $userId]);
            }
        }

        // Log final status
        // Log::info('Final auth status', [
        //     'auth_check' => Auth::guard('tenants')->check(),
        //     'default_guard' => Auth::getDefaultDriver(),
        //     'user_id' => Auth::guard('tenants')->id(),
        // ]);

        return $next($request);
    }
}
