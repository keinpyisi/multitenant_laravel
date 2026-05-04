<?php

namespace App\Http\Middleware;

use App\Enums\ACCESS;
use App\Models\Tenant\Back\User;
use App\Models\Tenant\Front\FrontUser;
use App\Models\Tenant\Tenant;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware to enforce authentication for backend and frontend tenant routes.
 *
 * Responsibilities:
 * - Ensures session is available
 * - Restores tenant authentication from session if not authenticated
 * - Issues fresh access tokens with expiration
 * - Redirects unauthenticated users to appropriate login route
 */
class TenentAuthMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     * @return Response
     */
    public function handle(Request $request, Closure $next)
    {
        // Start session if not started
        if (! $request->hasSession()) {
            $request->setLaravelSession(app('session')->driver());
        }

        $session = $request->session();
        // log_message('TenantAuth Initial Check', [
        //     'session_id' => $session->getId(),
        //     'has_session' => $request->hasSession(),
        //     'session_data' => $session->all()
        // ]);

        // Check if the user is authenticated
        $path = $request->path();
        $segments = explode('/', $path);
        if (count($segments) >= 2 && $segments[0] === ACCESS::BACKEND->value) {
            if ($segments[1] === 'admin') {
                $request->merge(['tenant_name' => 'admin']);
            } else {
                // Tenant routes
                $tenantSlug = $segments[1];
                $request->merge(['tenant_name' => $tenantSlug]);
                // Try to restore authentication
                if (! Auth::guard('tenants')->check()) {
                    $userId = $session->get('tenant_user_id');
                    $tenantUser = $session->get('tenant_user');

                    if ($userId && $tenantUser) {
                        $user = User::find($userId);
                        if ($user) {
                            Auth::guard('tenants')->login($user);
                            // Delete existing tokens (optional - if you want to invalidate all existing tokens)
                            // $user->tokens()->delete();
                            $now = Carbon::now(config('app.timezone', 'Asia/Tokyo'));

                            $expiration_time = $now->copy()->addDays(15);
                            if (! App::isProduction()) {
                                $expiration_time = now()->addMinutes(20);
                            }
                            // Create a new token that expires in 1 hour
                            $token = $user->createToken(
                                env('APP_NAME', 'Laravel'),
                                ['*'], // abilities
                                $expiration_time, // expiration
                            )->plainTextToken;
                            $session->put('bearer_token_back', $token);
                            // log_message('Auth restored', [
                            //     'user_id' => $userId,
                            //     'auth_check' => Auth::guard('tenants')->check()
                            // ]);
                        }
                    }
                }

                if (! Auth::guard('tenants')->check()) {
                    log_message('Authentication failed', [
                        'session_data' => $session->all(),
                    ]);

                    return redirect()->route('tenant.users.login', [
                        'tenant' => $request->route('tenant') ?? $segments[1],
                    ]);
                }
            }
        } elseif (count($segments) >= 2 && $segments[0] === ACCESS::FRONTEND->value) {
            // Try to restore authentication
            if (! Auth::guard('tenants_front')->check()) {
                $userId = $session->get('front_tenant_user_id');
                $tenantUser = $session->get('front_tenant_user');

                if ($userId && $tenantUser) {
                    $user = FrontUser::find($userId);
                    if ($user) {
                        Auth::guard('tenants_front')->login($user);
                        // log_message('Auth restored', [
                        //     'user_id' => $userId,
                        //     'auth_check' => Auth::guard('tenants')->check()
                        // ]);
                        // Delete existing tokens (optional - if you want to invalidate all existing tokens)
                        // $user->tokens()->delete();
                        $now = Carbon::now(config('app.timezone', 'Asia/Tokyo'));

                        $expiration_time = $now->copy()->addDays(15);
                        if (! App::isProduction()) {
                            $expiration_time = now()->addMinutes(20);
                        }
                        // Create a new token that expires in 1 hour
                        $token = $user->createToken(
                            env('APP_NAME', 'Laravel'),
                            ['*'], // abilities
                            $expiration_time, // expiration
                        )->plainTextToken;
                        $session->put('bearer_token_front', $token);
                    }
                }
            }

            if (! Auth::guard('tenants_front')->check()) {
                log_message('Authentication failed', [
                    'session_data' => $session->all(),
                ]);

                return redirect()->route('tenant.front.users.login', [
                    'tenant' => $request->route('tenant') ?? $segments[1],
                ]);
            }
        }

        return $next($request);
    }
}
