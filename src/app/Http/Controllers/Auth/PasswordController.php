<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Class PasswordController
 *
 * Handles updating the authenticated user's password.
 */
class PasswordController extends Controller
{
    /**
     * Update the authenticated user's password.
     *
     * Validates the current password and the new password fields. Upon success,
     * the user's password is updated and the response redirects back with a status message.
     *
     * @param  Request  $request  The HTTP request containing current and new passwords.
     * @return RedirectResponse Redirects back with a success message.
     *
     * @throws ValidationException If validation fails.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('status', 'password-updated');
    }
}
