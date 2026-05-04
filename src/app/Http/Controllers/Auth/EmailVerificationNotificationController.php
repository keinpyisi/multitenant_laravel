<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Class EmailVerificationNotificationController
 *
 * Handles sending a new email verification link to users who haven't verified their email address yet.
 */
class EmailVerificationNotificationController extends Controller
{
    /**
     * Send a new email verification notification.
     *
     * If the user has already verified their email, redirects to the dashboard.
     * Otherwise, sends a new verification email and returns with a success status.
     *
     * @param  Request  $request  The incoming HTTP request instance.
     * @return RedirectResponse Redirects to the dashboard or back with a status message.
     */
    public function store(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'verification-link-sent');
    }
}
