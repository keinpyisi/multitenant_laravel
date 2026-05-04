<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Middleware to handle authentication for admin routes.
 *
 * Public routes (e.g. login/logout) bypass auth checks.
 * All other routes require a valid 'admin' guard session.
 */
class AdminAuthMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $routeName = $request->route()?->getName();

        // Log::info('Route name:', ['name' => $routeName]);

        $publicRoutes = [
            'admin.users.login',
            'admin.users.check_login',
            'admin.users.logout',
            'admin.api.filemanager.raw',
            'admin.api.filemanager.download',
            'admin.api.filemanager.excel',
        ];

        if (in_array($routeName, $publicRoutes)) {
            return $next($request); // Skip auth check
        }
        if ($request->bearerToken() || $request->expectsJson() || $request->is('api/*')) {
            return $next($request);
        }
        if (! Auth::guard('admin_web')->check() && ! Auth::guard('admin_api')->check()) {
            $session = $request->session();
            $userId = $session->get('admin_user_id');
            $user = User::find($userId);
            if (! $user) {
                log_message('No Admin User');
                Auth::guard('web')->logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                return redirect()->route('admin.users.login');
            }
            Auth::guard('admin_web')->login($user);
            // $user->tokens()->delete();
            // Log::info(Auth::guard('admin')->check());
            // $route = $request->route();
            // Route name
            // Log::info('Route name:', ['name' => $route?->getName()]);

            // // Route parameters
            // Log::info('Route parameters:', $route?->parameters() ?? []);

            // // Full request URL
            // Log::info('Full URL:', ['url' => $request->fullUrl()]);

            // // HTTP method
            // Log::info('Method:', ['method' => $request->method()]);
            //  Force logout just in case any session artifacts exist

            $expiresAt = app()->isProduction() ? now()->addDays(15) : now()->addHours(2);
            $abilities = ['admin:all'];

            $plainText = $user->createToken('admin_api', $abilities, $expiresAt)->plainTextToken;
            $session->put('bearer_token_back_admin', $plainText);
            $session->save();
        }

        return $next($request);
    }
}
