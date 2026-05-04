<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Class VerifyEmailController
 *
 * Handles email verification when a user clicks the email verification link.
 *
 * This controller is invoked as a single-action controller via a route.
 */
class VerifyEmailController extends Controller
{
    /**
     * Mark the authenticated user's email address as verified.
     *
     * If the email is already verified, redirects immediately. If verification is successful,
     * the Verified event is fired and the user is redirected to the dashboard with a query parameter.
     *
     * @param  EmailVerificationRequest  $request  The verification request from the signed URL.
     * @return RedirectResponse Redirects to the intended dashboard route.
     */
    public function __invoke(EmailVerificationRequest $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
        }

        if ($request->user()->markEmailAsVerified()) {
            event(new Verified($request->user()));
        }

        return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
    }
}
