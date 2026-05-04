<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Class EmailVerificationPromptController
 *
 * Handles displaying the email verification prompt or redirecting
 * the user if their email is already verified.
 *
 * This controller is invoked as a single-action controller.
 */
class EmailVerificationPromptController extends Controller
{
    /**
     * Handle the incoming request to show the email verification prompt.
     *
     * If the user's email is already verified, redirects to the dashboard.
     * Otherwise, returns the verification view.
     *
     * @param  Request  $request  The HTTP request instance containing user context.
     * @return RedirectResponse|View Redirect to dashboard if verified, or show the verify-email view.
     */
    public function __invoke(Request $request): RedirectResponse|View
    {
        return $request->user()->hasVerifiedEmail()
          ? redirect()->intended(route('dashboard', absolute: false))
          : view('auth.verify-email');
    }
}
