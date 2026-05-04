<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Class AuthController
 *
 * Handles authentication for the admin panel (web guard).
 */
class AuthController extends Controller
{
    /**
     * Redirect path after logout or failed login.
     *
     * @var string
     */
    protected $redirectTo = 'backend/admin/login';

    /**
     * Show the login form for admin users.
     *
     * @return View|RedirectResponse
     */
    public function showLoginForm()
    {
        if (Auth::guard('admin_web')->check()) {
            return redirect()->intended(route('admin.tenants.index', absolute: false));
        }
        // Forget the cookies
        // Ensure clean session state
        if (session()->has('auth.guards.admin_web')) {
            Auth::guard('admin_web')->logout();
        }

        return view('admin.auth.login');
    }

    /**
     * Handle the login request for admin users.
     */
    public function login(LoginRequest $request): RedirectResponse
    {
        try {
            $request->authenticate();
            $request->session()->regenerate();

            // ── Fix: sanitize intended URL if it's an asset like favicon/css/js/img ──
            if ($intended = $request->session()->get('url.intended')) {
                if (preg_match('#/(favicon(\.(ico|svg))?|.+\.(css|js|png|jpg|jpeg|gif|webp|ico))(\?.*)?$#i', $intended)) {
                    $request->session()->forget('url.intended');
                }
            }

            // token & cookie issuance
            $token = $request->session()->get('bearer_token_back_admin');
            $secure = App::environment('production');
            $day = $secure ? 60 : 7;

            $cookie = Cookie::make(
                'authToken-laravel-admin',
                $token,
                60 * 24 * $day, // minutes (7 days)
                '/backend/admin/', // path
                null, // domain (null = current host)
                $secure, // secure => true only in production (HTTPS)
                false, // httpOnly => false so JS can read it
                false, // raw
                'Lax', // sameSite
            );

            // Always prefer tenants index after sanitization
            return redirect()->intended(route('admin.tenants.index', absolute: false))->withCookie($cookie);
        } catch (ValidationException $ex) {
            throw $ex;
        } catch (Exception $ex) {
            log_message('Error occurred during login : ', ['exception' => $ex->getMessage()]);

            return redirect($this->redirectTo);
        }
    }

    /**
     * Logout the current authenticated admin user and redirect to login.
     *
     * @return RedirectResponse
     */
    public function logout(Request $request)
    {
        Auth::guard('admin_web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect($this->redirectTo)->withCookie(
            Cookie::forget('authToken-laravel-admin', '/', null, false, false, 'Lax'),
        );
    }

    public function admin_api_login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'login_id' => ['required', 'exists:users,login_id'],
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
        if (! Auth::guard('admin_api')->attempt($request->only('login_id', 'password'))) {
            return response()->json(
                [
                    'message' => 'Invalid login credentials.',
                ],
                401,
            );
        }

        // Get authenticated user
        $user = Auth::guard('admin_api')->user();
        $user->load([
            'roles' => function ($query) {
                $query->where('guard_name', 'tenants')->with('permissions');
            },
            'permissions' => function ($query) {
                $query->where('guard_name', 'tenants');
            },
        ]);

        // Only delete tokens if you want single-session behavior
        // $user->tokens()->delete();
        $now = Carbon::now(config('app.timezone', 'Asia/Tokyo'));

        $expiration_time = $now->copy()->addMinutes((int) config('session.lifetime'));
        $token = $$user->createToken('admin-token')->plainTextToken;
        DB::table('personal_access_tokens')
            ->where('tokenable_id', $user->id)
            ->update(['expires_at' => $expiration_time]);
        $return = [
            'message' => 'Backend Admin Login successful',
            'user' => [
                'id' => $user->id,
                'login_id' => $user->login_id,
                'roles' => $user->roles->map(function ($role) {
                    return [
                        'id' => $role->id,
                        'name' => $role->name,
                        'guard_name' => $role->guard_name,
                        // 必要に応じて追加のロール情報
                        'permissions' => $role->permissions->pluck('name'),
                    ];
                }),
                'direct_permissions' => $user->permissions->pluck('name'),
                'expiration_time' => $expiration_time,
            ],
            'token' => $token,
        ];

        return json_send(JsonResponse::HTTP_OK, $return);
    }
}
