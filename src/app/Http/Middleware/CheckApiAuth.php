<?php

namespace App\Http\Middleware;

use App\Enums\ACCESS;
use App\Http\Traits\DBTraits;
use App\Http\Traits\UtalityTraits;
use App\Models\Base\Tenant;
use Carbon\Carbon;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware to validate API authentication via Sanctum tokens,
 * and dynamically configure tenant or admin schema settings.
 *
 * Handles:
 * - Route context parsing (backend/frontend)
 * - Dynamic schema switching
 * - Token expiration checks
 * - Token renewal
 * - Tenant or admin separation
 */
class CheckApiAuth
{
    use DBTraits;
    use UtalityTraits;

    /**
     * Handle an incoming request and validate Sanctum authentication.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->path();
        $segments = explode('/', $path);
        if (count($segments) >= 3 && $segments[1] === ACCESS::BACKEND->value) {
            $auth = $this->handleBackendRoutes($request, $segments[2]);
            if ($auth == false) {
                return $this->error_send(Response::HTTP_UNAUTHORIZED, new AuthenticationException('トークン期限切れ'));
            }
        } elseif (count($segments) >= 2 && $segments[1] === ACCESS::FRONTEND->value) {
            $auth = $this->handleFrontendRoutes($request, $segments[2]);
            if ($auth == false) {
                return $this->error_send(Response::HTTP_UNAUTHORIZED, new AuthenticationException('トークン期限切れ'));
            }
        }
        $check = Auth::guard('sanctum')->check();
        if ($request->is('api/*') || $request->expectsJson()) {
            if (! $request->bearerToken() || ! $check) {
                return $this->error_send(Response::HTTP_UNAUTHORIZED, new AuthenticationException('認証されていません'));
            }
        }
        auth()->shouldUse('sanctum');
        $token = $request->user()->currentAccessToken();
        // If token has expires_at and it's in the past
        // if ($token->expires_at && now()->gt($token->expires_at)) {
        //   $token->delete();
        //   return $this->error_send(Response::HTTP_UNAUTHORIZED, new AuthenticationException('トークン期限切れ'));
        // }
        $now = Carbon::now(config('app.timezone', 'Asia/Tokyo'));

        $expiration_time = $now->copy()->addDays(15);
        if (! App::isProduction()) {
            $expiration_time = $now->copy()->addDays(15);
        }
        $token->expires_at = $expiration_time;
        $token->last_used_at = $now;
        $token->save();

        // Calculate remaining time
        $remainingTime = $now->copy()->diffInSeconds($token->expires_at->setTimezone(config('app.timezone', 'Asia/Tokyo')));
        $request->merge(['token_expires_in' => $remainingTime]);
        $request->merge([
            'token_expires_at' => $token->expires_at
                ->setTimezone(config('app.timezone', 'Asia/Tokyo'))
                ->format('Y-m-d H:i:s'),
        ]);

        return $next($request);
    }

    /**
     * Handle authentication logic for backend routes.
     *
     * @param  string  $tenantSlug
     * @return bool
     */
    private function handleBackendRoutes(Request $request, $tenantSlug)
    {
        if ($tenantSlug === 'admin') {
            return $this->setAdminConfig($request);
        } else {
            return $this->setTenantConfig($request, $tenantSlug);
        }
    }

    /**
     * Handle authentication logic for frontend routes.
     *
     * @param  string  $tenantSlug
     * @return bool
     */
    private function handleFrontendRoutes(Request $request, $tenantSlug)
    {
        if ($tenantSlug === 'admin') {
            abort(404);
        } else {
            return $this->setTenantConfig($request, $tenantSlug);
        }
    }

    /**
     * Configure common schema and validate admin token.
     *
     * @return bool
     */
    private function setAdminConfig(Request $request)
    {
        // Set the schema only if necessary
        // Define a 'common' connection dynamically or in config/database.php
        $this->changeDB('common');
        $token = Cache::remember('admin_token:'.$request->bearerToken(), 300, function () use ($request) {
            return PersonalAccessToken::findToken($request->bearerToken());
        });
        // $token = PersonalAccessToken::findToken($request->bearerToken());

        if (! $token || ($token->expires_at && now()->gt($token->expires_at))) {
            return false;
        }

        return true;
    }

    /**
     * Configure tenant schema and validate tenant token.
     *
     * @param  string  $tenantSlug
     * @return bool
     */
    private function setTenantConfig(Request $request, $tenantSlug)
    {
        // Cache tenant lookup to reduce DB queries
        $tenant = Cache::remember("tenant:{$tenantSlug}", now()->addDays(15), function () use ($tenantSlug) {
            return Tenant::where('domain', $tenantSlug)->first(['id', 'database', 'domain']);
        });
        if (! $tenant) {
            abort(404, 'Tenant Not Found');
        }
        // $token = PersonalAccessToken::findToken($request->bearerToken());
        $token = Cache::remember('tenant_token:'.$request->bearerToken(), now()->addDays(15), function () use ($request) {
            return PersonalAccessToken::findToken($request->bearerToken());
        });
        if ((empty($token) && ! $token) || ($token->expires_at && now()->gt($token->expires_at))) {
            Log::error($request->bearerToken());
            Log::error($token);
            if (! empty($token)) {
                Log::error($token->expires_at);
                Log::error(now()->gt($token->expires_at));
            }

            // return $this->error_send(Response::HTTP_UNAUTHORIZED, new AuthenticationException('トークン期限切れ'));
            return false;
        }

        return true;
    }
}
