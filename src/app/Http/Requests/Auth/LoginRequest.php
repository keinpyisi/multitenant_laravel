<?php

namespace App\Http\Requests\Auth;

use App\Http\Traits\DBTraits;
use App\Models\Tenant\Back\TenantLoginHistory;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Class LoginRequest
 *
 * Handles validation and authentication logic for admin, tenant, and front-tenant users.
 */
class LoginRequest extends FormRequest
{
    use DBTraits;

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool Always returns true for this request
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validation rules for login credentials.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'login_id' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate an admin user.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        // Avoid redundant DB query
        $this->changeDB('common');
        $this->ensureIsNotRateLimited();

        $admin = User::where('login_id', $this->login_id)->first();
        if (! $admin || ! Hash::check($this->password, $admin->password)) {
            log_message(['login_id' => trans('auth.failed')]);
            throw ValidationException::withMessages(['login_id' => trans('auth.failed')]);
        }
        // 1) Web session login for admin panel
        $guard = Auth::guard('admin_web');
        if ($guard instanceof SessionGuard) {
            $web_guard = Auth::guard('web');
            $guard->login($admin, $this->boolean('remember'));
            $web_guard->login($admin, $this->boolean('remember'));
        } else {
            Auth::setUser($admin);
        }

        // 2) Mint an admin_api token for Bearer auth (optionally revoke prior)
        $admin->tokens()->where('name', 'admin_api')->delete();

        $abilities = ['admin:all'];
        $expiresAt = app()->isProduction() ? now()->addDays(15) : now()->addHours(2);

        $plainText = $admin->createToken('admin_api', $abilities, $expiresAt)->plainTextToken;

        // 3) Expose token to the web UI (choose one: session OR cookie)
        $session = $this->session();
        $session->put('bearer_token_back_admin', $plainText);
        $session->put('admin_user_id', $admin->id);
        $session->put('admin_auth', true);
        $session->put('admin_user', $admin->only(['id', 'login_id', 'name']));
        $session->save();
        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Authenticate a backend tenant user and store session data.
     *
     * @throws ValidationException
     */
    public function authenticate_tenant(): void
    {
        $this->ensureIsNotRateLimited();
        $user = \App\Models\Tenant\Back\User::where('login_id', $this->login_id)
            ->where('del_flag', '!=', \App\Models\Tenant\Back\User::STATUS_DELETED)
            ->first();

        if ($user && $user->locked_until && now()->lt($user->locked_until)) {
            $this->session()->flash(
                'login_lock_message',
                __('auth.throttle', ['seconds' => now()->diffInMinutes($user->locked_until)]),
            );
            throw ValidationException::withMessages([
                'login_lock_message' => __('auth.throttle', ['seconds' => now()->diffInMinutes($user->locked_until)]),
            ]);
        }

        if ($user && Auth::guard('tenants')->attempt($this->only('login_id', 'password'), $this->boolean('remember'))) {
            $this->session()->regenerate();
            $user = Auth::guard('tenants')->user();
            \App\Models\Tenant\Back\User::where('id', $user->id)->update([
                'failed_logins' => 0,
                'locked_until' => null,
                'last_login_at' => now(),
            ]);
            $session = $this->session();
            TenantLoginHistory::create([
                'user_id' => $user->id,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'logged_in_at' => now(),
                'system_name' => env('APP_NAME', 'Laravel'),
            ]);

            // Store authentication data
            $token = $user->createToken(env('APP_NAME', 'Laravel'))->plainTextToken;
            $session->put('bearer_token_back', $token);
            $session->put('tenant_user_id', $user->id);
            $session->put('tenant_auth', true);
            $session->put('tenant_user', $user->only(['id', 'login_id', 'tenant_id']));

            // Force save session
            $session->save();

            // log_message('Authentication Success', [
            //     'session_id' => $session->getId(),
            //     'user_id' => $user->id,
            //     'session_data' => $session->all()
            // ]);

            RateLimiter::clear($this->throttleKey());

            return;
        }

        RateLimiter::hit($this->throttleKey());
        if ($user) {
            $user->failed_logins += 1;

            if ($user->failed_logins >= 5) {
                $this->session()->flash(
                    'login_lock_message',
                    'ログイン試行の回数が上限に達しました。10分後に再度お試しください。',
                );

                $user->locked_until = now()->addMinutes(10);
                log_message('User locked due to too many failed login attempts.', [
                    'login_id' => $this->login_id,
                    'ip_address' => $this->ip(),
                    'user_agent' => $this->userAgent(),
                    'tenant' => current_tenant(),
                    'locked_until' => $user->locked_until,
                ]);
            } else {
                $this->session()->flash(
                    'login_attempt_message',
                    "ログイン試行に失敗しました（現在 {$user->failed_logins} 回／上限 5 回）。続けて失敗するとアカウントが一時的にロックされます。",
                );

                log_message('Login failed attempt', [
                    'login_id' => $this->login_id,
                    'attempt' => $user->failed_logins,
                    'ip_address' => $this->ip(),
                    'user_agent' => $this->userAgent(),
                    'tenant' => current_tenant(),
                ]);
            }

            $user->save();
        } else {
            // Track credential stuffing / user enumeration attempts against unknown IDs.
            log_message('Login failed attempt (unknown login_id)', [
                'login_id' => $this->login_id,
                'ip_address' => $this->ip(),
                'user_agent' => $this->userAgent(),
                'tenant' => current_tenant(),
            ]);
        }
        throw ValidationException::withMessages([
            'login_id' => trans('auth.failed'),
        ]);
    }

    /**
     * Authenticate a frontend tenant user and store session data.
     *
     * @throws ValidationException
     */
    public function authenticate_front_tenant(): void
    {
        $this->ensureIsNotRateLimited();
        if (Auth::guard('tenants_front')->attempt($this->only('login_id', 'password'), $this->boolean('remember'))) {
            $this->session()->regenerate();
            $user = Auth::guard('tenants_front')->user();

            $session = $this->session();

            // Store authentication data
            $token = $user->createToken(env('APP_NAME', 'Laravel'))->plainTextToken;
            $session->put('bearer_token_front', $token);
            $session->put('front_tenant_user_id', $user->id);
            $session->put('front_tenant_auth', true);
            $session->put('front_tenant_user', $user->only(['id', 'login_id', 'tenant_id']));

            // Force save session
            $session->save();

            RateLimiter::clear($this->throttleKey());

            return;
        }

        RateLimiter::hit($this->throttleKey());
        throw ValidationException::withMessages([
            'login_id' => trans('auth.failed'),
        ]);
    }

    /**
     * Ensure the login attempt is not rate-limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'login_id' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Generate a unique throttle key using login_id and IP address.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('login_id')).'|'.$this->ip());
    }
}
