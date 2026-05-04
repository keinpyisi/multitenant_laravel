<?php

namespace App\Http\Controllers\Tenant\Front;

use App\Enums\TenantContextKey;
use App\Http\Controllers\Controller;
use App\Http\Facades\TenantContext;
use App\Http\Requests\Auth\LoginRequest;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Class AuthController
 *
 * Handles frontend tenant authentication actions such as login, logout, and token generation.
 */
class AuthController extends Controller
{
    /**
     * Show the login form for tenant front users.
     *
     * @return RedirectResponse|View
     */
    public function showLoginForm(Request $request)
    {
        if (Auth::guard('tenants_front')->check()) {
            return redirect()->intended(
                route(
                    'tenant.client.index',
                    ['tenant' => TenantContext::get(TenantContextKey::TENANT_NAME->value)],
                    absolute: false,
                ),
            );
        }
        // Forget the cookies
        Auth::guard('tenants_front')->logout();

        return response()->view('tenant.Front.auth.login');
    }

    /**
     * Handle a login request for tenant front users.
     *
     * @return RedirectResponse
     */
    public function login(LoginRequest $request)
    {
        try {
            $request->authenticate_front_tenant();

            // log_message('Login successful', [
            //   'session_id' => $request->session()->getId(),
            //   'auth_check' => Auth::guard('tenants_front')->check(),
            //   'session_data' => $request->session()->all(),
            // ]);

            return redirect()->intended(
                route(
                    'tenant.front.client.index',
                    ['tenant' => TenantContext::get(TenantContextKey::TENANT_NAME->value)],
                    absolute: false,
                ),
            );
        } catch (ValidationException $ex) {
            throw $ex;
        } catch (Exception $ex) {
            log_message('Error occurred during login : ', [
                'exception' => $ex->getMessage(),
            ]);

            return redirect(
                route(
                    'tenant.front.users.login',
                    ['tenant' => TenantContext::get(TenantContextKey::TENANT_NAME->value)],
                    absolute: false,
                ),
            );
        }
    }

    /**
     * Log the tenant front user out and invalidate the session.
     *
     * @return RedirectResponse
     */
    public function logout(Request $request)
    {
        Auth::guard('tenants_front')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect(
            route(
                'tenant.front.users.login',
                ['tenant' => TenantContext::get(TenantContextKey::TENANT_NAME->value)],
                absolute: false,
            ),
        );
    }

    /**
     * Handle API login and return a token for frontend users.
     *
     * @return JsonResponse
     */
    public function front_api_login(Request $request, string $tenant_name)
    {
        // Validate request data
        $validator = Validator::make($request->all(), [
            'login_id' => ['required', 'exists:front_users,login_id'],
            'password' => ['required'],
        ]);

        if ($validator->fails()) {
            return response()->json(
                [
                    'message' => $validator->errors(),
                ],
                400,
            );
        }
        // Check if credentials are correct
        if (! Auth::guard('tenants_front')->attempt($request->only('login_id', 'password'))) {
            return response()->json(
                [
                    'message' => 'Invalid login credentials.',
                ],
                401,
            );
        }

        // Get authenticated user
        $user = Auth::guard('tenants_front')->user();

        // Create a new token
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
        $return = [
            'message' => 'Backend Login successful',
            'user' => [
                'id' => $user->id,
                'login_id' => $user->login_id,
                'tenant_id' => $user->tenant_id,
            ],
            'token' => $token,
        ];

        return json_send(JsonResponse::HTTP_OK, $return);
    }
}
