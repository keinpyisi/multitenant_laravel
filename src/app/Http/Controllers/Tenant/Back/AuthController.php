<?php

namespace App\Http\Controllers\Tenant\Back;

use App\Enums\Tenant;
use App\Enums\TenantContextKey;
use App\Http\Controllers\Controller;
use App\Http\Facades\TenantContext;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Class AuthController
 * Handles tenant authentication logic (login form, API login, logout).
 */
class AuthController extends Controller
{
    /**
     * Show the tenant login form.
     */
    public function showLoginForm(Request $request)
    {
        // Defer logout — this could erase session prematurely
        if (Auth::guard('tenants')->check()) {
            // Logout and clear session if possible, but avoid redirect loop
            Auth::guard('tenants')->logout();

            try {
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
            } catch (Throwable $e) {
                // Ignore session failures (e.g. Redis down)
            }

            // Build the tenant session cookie name
            $tenantSlug = preg_replace('/[^a-z0-9_\-]/i', '_', TenantContext::get(TenantContextKey::TENANT_NAME->value));
            $cookieName = 'laravel_'.$tenantSlug.'_session';

            $path = config('session.path', '/');
            $domain = config('session.domain');

            return response()
                ->view('tenant.Back.auth.login')
                ->withCookie(Cookie::forget($cookieName, $path, $domain))
                ->withCookie(Cookie::forget('authToken-laravel', '/', $domain));
        }

        return view('tenant.Back.auth.login');
    }

    /**
     * Authenticate the tenant user using a custom LoginRequest.
     */
    public function login(LoginRequest $request)
    {
        try {
            $request->authenticate_tenant();
            $request->session()->forget('url.intended');

            // log_message('Login successful', [
            //   'session_id' => $request->session()->getId(),
            //   'auth_check' => Auth::guard('tenants')->check(),
            //   'session_data' => $request->session()->all(),
            // ]);

            // Retrieve the token you just created in authenticate()
            $token = $request->session()->get('bearer_token_back_admin');

            // Build a JS-readable cookie (HttpOnly=false) with SameSite=Lax.
            $secure = App::environment('production'); // true if APP_ENV=production
            $day = 7;
            if ($secure) {
                $day = 60;
            }
            $cookie = Cookie::make(
                'authToken-laravel',
                $token,
                60 * 24 * $day, // minutes (7 days)
                '/backend/'.current_tenant().'/', // path
                null, // domain (null = current host)
                $secure, // secure => true only in production (HTTPS)
                false, // httpOnly => false so JS can read it
                false, // raw
                'Lax', // sameSite
            );

            return redirect()
                ->intended(
                    route(
                        'tenant.home.index',
                        ['tenant' => TenantContext::get(TenantContextKey::TENANT_NAME->value)],
                        absolute: false,
                    ),
                )
                ->withCookie($cookie);
        } catch (ValidationException $e) {
            log_message('Login locked', [
                'Validation Error' => $e->errors(),
            ]);
            // Let Laravel auto-handle the error messages
            // Create the ViewErrorBag and attach MessageBag manually
            $errorBag = new ViewErrorBag;
            $errorBag->put('default', new MessageBag($e->errors()));

            return view('tenant.Back.auth.login', [
                'errors' => $errorBag,
            ]);
        } catch (Throwable $ex) {
            log_message('Error occurred during login', [
                'exception' => $ex->getMessage(),
                'file' => $ex->getFile(),
                'line' => $ex->getLine(),
            ]);

            return redirect()->route('tenant.users.login', [
                'tenant' => TenantContext::get(TenantContextKey::TENANT_NAME->value),
            ]);
        }
    }

    /**
     * Login via API and return user details with token.
     *
     * @return JsonResponse
     */
    public function back_api_login(Request $request, string $tenant_name)
    {
        // 1) Validate
        $v = Validator::make($request->all(), [
            'login_id' => ['required', 'string'], // avoid leaking existence; check via attempt()
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        if ($v->fails()) {
            return response()->json(
                [
                    'status' => 400,
                    'message' => '入力内容を確認してください。',
                    'errors' => $v->errors(),
                ],
                400,
            );
        }

        // 2) Attempt auth against tenants guard
        $credentials = $request->only('login_id', 'password');
        $remember = $request->boolean('remember');

        if (! Auth::guard('tenants')->attempt($credentials, $remember)) {
            log_message('API login failed attempt', [
                'login_id' => (string) $request->input('login_id'),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'tenant' => $tenant_name,
                'endpoint' => 'back_api_login',
            ]);

            return response()->json(
                [
                    'status' => 401,
                    'message' => 'Invalid login credentials.',
                ],
                401,
            );
        }

        /** @var User $user */
        $user = Auth::guard('tenants')->user();

        // 3) Load role/permission context (tenants guard only)
        $user->load([
            'roles' => function ($q) {
                $q->where('guard_name', 'tenants')->with('permissions');
            },
            'permissions' => function ($q) {
                $q->where('guard_name', 'tenants');
            },
        ]);

        // 4) Token lifetime (remember → longer)
        $now = Carbon::now(config('app.timezone', 'Asia/Tokyo'));
        $minutes = $remember ? 60 * 24 * 14 : (int) config('session.lifetime'); // 14d vs session.lifetime
        $expiresAt = $now->copy()->addMinutes($minutes);

        // Optional: single-session behavior
        // $user->tokens()->delete();

        // 5) Create Sanctum token (abilities: all)
        $plain = $user->createToken(config('app.name', 'Laravel'), ['*'], $expiresAt)->plainTextToken;

        // (Some Sanctum versions don’t persist expires_at; enforce it)
        DB::table('personal_access_tokens')
            ->where('tokenable_type', get_class($user))
            ->where('tokenable_id', $user->getKey())
            ->latest('id')
            ->limit(1)
            ->update(['expires_at' => $expiresAt]);

        // 6) Build payload
        $data = [
            'message' => 'Backend Login successful',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'login_id' => $user->login_id,
                    'tenant_id' => $user->tenant_id,
                    'roles' => $user->roles->map(
                        fn ($role) => [
                            'id' => $role->id,
                            'name' => $role->name,
                            'guard_name' => $role->guard_name,
                            'permissions' => $role->permissions->pluck('name'),
                        ],
                    ),
                    'direct_permissions' => $user->permissions->pluck('name'),
                    'expiration_time' => $expiresAt->toIso8601String(),
                ],
            ],
            // Keep "token" at top-level for your frontend (it checks token OR data.token)
            'token' => $plain,
            'customized' => in_array($tenant_name, array_column(Tenant::cases(), 'value'), true),
        ];

        // 7) Also set a front-readable cookie so your JS can read it
        //    NOTE: HttpOnly=false because your bootstrap reads via document.cookie.
        //    Secure=true in production (HTTPS).
        $cookieName = 'authToken-laravel';
        $cookieMinutes = $minutes; // same as token lifetime
        $secure = app()->environment('production'); // true on prod (HTTPS)
        $cookie = cookie(
            $cookieName,
            $plain,
            $cookieMinutes,
            '/', // path
            null, // domain (null = current host)
            $secure, // secure
            false, // httpOnly (must be false so JS can read)
            false, // raw
            'Lax', // SameSite
        );

        return response()->json($data, 200)->cookie($cookie);
    }

    /**
     * Logout the current tenant user and invalidate session.
     *
     * @return RedirectResponse
     */
    public function logout(Request $request)
    {
        Auth::guard('tenants')->logout();

        try {
            $request->session()?->invalidate();
            $request->session()?->regenerateToken();
        } catch (Throwable $e) {
        }

        // Build the tenant session cookie name
        $tenantSlug = preg_replace('/[^a-z0-9_\-]/i', '_', TenantContext::get(TenantContextKey::TENANT_NAME->value));
        $cookieName = 'laravel_'.$tenantSlug.'_session';

        $path = config('session.path', '/');
        $domain = config('session.domain'); // e.g. ".example.com" if you use subdomains

        return redirect()
            ->route('tenant.users.login', ['tenant' => TenantContext::get(TenantContextKey::TENANT_NAME->value)])
            ->withCookie(Cookie::forget($cookieName, $path, $domain))
            ->withCookie(Cookie::forget('authToken-laravel', '/', $domain));
    }

    public function logout_api(Request $request, string $tenant)
    {
        // If your TenantContext middleware runs, it's already set.
        // Otherwise you can set it from $tenant here if needed.

        try {
            Auth::guard('tenants')->logout();
        } catch (Throwable $e) {
        }

        try {
            $request->session()?->invalidate();
            $request->session()?->regenerateToken();
        } catch (Throwable $e) {
        }

        $tenantSlug = preg_replace('/[^a-z0-9_\-]/i', '_', $tenant);
        $cookieName = 'laravel_'.$tenantSlug.'_session';

        $path = config('session.path', '/');
        $domain = config('session.domain');

        return response()
            ->noContent()
            ->withCookie(Cookie::forget($cookieName, $path, $domain))
            ->withCookie(Cookie::forget('authToken-laravel', '/', $domain));
    }

    public static function extract_sso_token(Request $request): ?string
    {
        $raw = $request->header('X-SSO-Token') ?: $request->query('token') ?: $request->query('sso_token');
        $raw = is_string($raw) ? trim($raw) : null;

        // Guard common bad cases like "Bearer null"
        if (! $raw || strtolower($raw) === 'null' || $raw === 'undefined') {
            return null;
        }

        return $raw;
    }

    public function back_sso_login(Request $request)
    {
        try {
            $user = null;
            $raw = $this->extract_sso_token($request);

            // ---------- SSO path (preferred) ----------
            if ($raw) {
                $hash = $raw;

                $user = \App\Models\Tenant\Back\User::query()->active()->where('sso_token_hash', $hash)->first();
                if (! $user) {
                    abort(401);
                }

                // Optional: enforce one-time or time-bounded tokens
                // If you store columns like sso_token_used_at / sso_token_expires_at, enforce them here.
                // Example one-time token gate:
                // if ($user->sso_token_used_at) {
                //     throw ValidationException::withMessages(['token' => trans('auth.token_used')]);
                // }

                // Tenant safety (if TenantContext is set)
                $ctxTenantId = TenantContext::get(TenantContextKey::TENANT_ID->value);
                if (isset($user->tenant_id) && $ctxTenantId && (int) $user->tenant_id !== (int) $ctxTenantId) {
                    throw ValidationException::withMessages(['token' => 'SSOトークン無効です']);
                }
                $request->session()->forget('url.intended');
                // Guard login without password
                Auth::guard('tenants')->login($user, remember: false);
                $request->session()->regenerate();

                // Reset counters & history
                \App\Models\Tenant\Back\User::whereKey($user->id)->update([
                    'failed_logins' => 0,
                    'locked_until' => null,
                    'last_login_at' => now(),
                    'sso_token_used_at' => now(), // uncomment if enforcing one-time use
                ]);

                // Session metadata
                $session = $request->session();
                $token = $user->createToken(env('APP_NAME', 'Laravel'))->plainTextToken;
                $session->put('bearer_token_back', $token); // reuse SSO token (or your rotated token if you rotate below)
                $session->put('tenant_user_id', $user->id);
                $session->put('tenant_auth', true);
                $session->put('tenant_user', $user->only(['id', 'login_id', 'tenant_id']));
                $session->save();

                RateLimiter::clear($request->ip());

                // Optional: rotate SSO token so it becomes one-time-use
                // $newRaw = bin2hex(random_bytes(32));
                // $user->forceFill([
                //     'sso_token_hash'    => hash('sha256', $newRaw),
                //     'sso_token_used_at' => now(),
                // ])->save();
                // $raw = $newRaw; // switch cookie to the rotated token

                // Front-end cookie for JS (SameSite=Lax)
                // $secure = App::environment('production');
                // $days = $secure ? 60 : 7;
                $secure = true; // cross-site requires Secure=true
                $cookie = Cookie::make(
                    'authToken-laravel',
                    $raw,
                    60 * 24 * 60, // or your $days calc
                    '/backend/'.current_tenant(),
                    null,
                    $secure, // Secure = true
                    false, // HttpOnly = false if JS reads it
                    false,
                    'None', // SameSite=None (critical)
                );

                return redirect()
                    ->intended(
                        route(
                            'tenant.home.index',
                            [
                                'tenant' => TenantContext::get(TenantContextKey::TENANT_NAME->value),
                            ],
                            false,
                        ),
                    )
                    ->withCookie($cookie);
            }
            abort(401);
        } catch (ValidationException $e) {
            abort(401);
        } catch (Throwable $ex) {
            log_message('Error occurred during login (SSO/password): ', ['exception' => $ex->getMessage()]);
            abort(401);
        }
    }
}
