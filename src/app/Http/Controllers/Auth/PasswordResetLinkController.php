<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Class PasswordResetLinkController
 *
 * Handles requests to display the password reset form and send password reset links to users.
 */
class PasswordResetLinkController extends Controller
{
    /**
     * Show the password reset link request form.
     *
     * @return View The view where users can enter their email to request a password reset link.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming request to send a password reset link.
     *
     * Validates the email and attempts to send a reset link via the Password broker.
     * Responds with a status message if successful, or returns errors otherwise.
     *
     * @param  Request  $request  The HTTP request containing the user's email.
     * @return RedirectResponse Redirects back with status or error message.
     *
     * @throws ValidationException If the email validation fails.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
        ]);

        // Rate limiting to prevent abuse
        $key = 'password-reset:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => "Too many attempts. Please try again in {$seconds} seconds."]);
        }
        RateLimiter::hit($key, 60);

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        $status = Password::sendResetLink($request->only('email'));

        return $status == Password::RESET_LINK_SENT
          ? back()->with('status', __($status))
          : back()
              ->withInput($request->only('email'))
              ->withErrors(['email' => __($status)]);
    }
}
