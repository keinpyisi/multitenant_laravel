<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Class NewPasswordController
 *
 * Handles the display and processing of password reset requests.
 */
class NewPasswordController extends Controller
{
    /**
     * Display the password reset form.
     *
     * @param  Request  $request  The incoming HTTP request containing reset token/email.
     * @return View The password reset view with request data.
     */
    public function create(Request $request): View
    {
        return view('auth.reset-password', ['request' => $request]);
    }

    /**
     * Handle an incoming new password submission.
     *
     * Validates the request and attempts to reset the password. If successful,
     * updates the password, regenerates the remember token, and fires the PasswordReset event.
     *
     * @param  Request  $request  The request containing the token, email, and new password.
     * @return RedirectResponse Redirects to login on success, or back with errors.
     *
     * @throws ValidationException If validation fails.
     */
    public function store(Request $request): RedirectResponse
    {
        $key = 'password-reset:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            return back()->withErrors(['email' => "Too many attempts. Try again in {$seconds} seconds."]);
        }
        RateLimiter::hit($key, 300); // 5 minutes
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'password_confirmation' => ['required'],
        ]);

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (
            $user,
        ) use ($request) {
            $user
                ->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])
                ->save();

            event(new PasswordReset($user));
        });

        // If the password was successfully reset, we will redirect the user back to
        // the application's home authenticated view. If there is an error we can
        // redirect them back to where they came from with their error message.
        return $status == Password::PASSWORD_RESET
          ? redirect()->route('login')->with('status', __($status))
          : back()
              ->withInput($request->only('email'))
              ->withErrors(['email' => __($status)]);
    }
}
