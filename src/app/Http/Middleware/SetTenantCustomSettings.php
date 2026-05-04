<?php

namespace App\Http\Middleware;

use App\Enums\ACCESS;
use App\Enums\DISK;
use App\Enums\Permission;
use App\Enums\TenantContextKey;
use App\Http\Facades\TenantContext;
use App\Http\Traits\UtalityTraits;
use App\Models\Tenant\Back\ExpensesOrder;
use App\Models\Tenant\Back\Product;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class SetTenantCustomSettings
{
    use UtalityTraits;

    // ✅ cache TTLs (tune freely)
    private int $ttlSettingsSeconds = 15552000; // 6 months

    private int $ttlPermissionsSeconds = 60; // 1 min (depends on your permission changes)

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->path();
        $segments = explode('/', $path);

        if (count($segments) >= 2 && $segments[0] === ACCESS::BACKEND->value) {
            $tenant_name = $segments[1];
            $this->setBackendTenantConfig($request, $tenant_name);
        } elseif (count($segments) >= 2 && $segments[0] === ACCESS::FRONTEND->value) {
            $tenant_name = $segments[1];
            $this->setFrontendTenantConfig($request, $tenant_name);
        } elseif (count($segments) >= 3 && $segments[1] === ACCESS::BACKEND->value) {
            $tenant_name = $segments[2];
            $this->setBackendTenantConfig($request, $tenant_name);
        } elseif (count($segments) >= 3 && $segments[1] === ACCESS::FRONTEND->value) {
            $tenant_name = $segments[2];
            $this->setFrontendTenantConfig($request, $tenant_name);
        }

        /**
         * ❌ DO NOT do this in middleware:
         * new Product();
         * new ExpensesOrder();
         *
         * If you need model boot methods, they run automatically when the model is used.
         * Instantiating models here adds overhead to every request.
         */

        return $next($request);
    }

    /**
     * Cache wrapper around getJson()
     * - tenant scoped
     * - folder + file scoped
     * - always returns array
     */
    private function getJsonCached(string $tenant, string $folder, string $file, ?int $ttlSeconds = null): array
    {
        // Use the trait's robust cached reader (auto-invalidates via mtime)
        return $this->getJsonCachedData($file, $folder, DISK::SETTING->value, $ttlSeconds ?? $this->ttlSettingsSeconds, $tenant) ?? [];
    }

    /**
     * Cache permissions snapshot per user+tenant (permission checks can be expensive)
     */
    private function getPermissionsCached(string $tenant): array
    {
        $userId = auth('tenants')->id() ?? (auth()->id() ?? 0);
        $key = "tenant:{$tenant}:user:{$userId}:permissions:v1";

        return Cache::remember($key, $this->ttlPermissionsSeconds, function () {
            // Note: has_any_permission() likely hits DB/Spatie cache; this reduces repeated calls.
            return collect(Permission::cases())->mapWithKeys(fn ($p) => [$p->name => has_any_permission([$p->value])])->all();
        });
    }

    private function setBackendTenantConfig($request, $tenant_name)
    {
     
        // ------------------------------------------------------------
        // permissions (cached)
        // ------------------------------------------------------------
        $request->merge(['UserPermissions' => $this->getPermissionsCached($tenant_name)]);

    }

    private function setFrontendTenantConfig($request, $tenant_name)
    {
        // TODO: implement (and use getJsonCached() when you add json reads)
    }
}
