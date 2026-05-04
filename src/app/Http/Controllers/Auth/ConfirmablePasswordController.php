<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Class ConfirmablePasswordController
 *
 * Handles the confirmation of the user's password for sensitive actions.
 */
class ConfirmablePasswordController extends Controller
{
    /**
     * Display the password confirmation view.
     *
     * @return View The view for confirming the user's password.
     */
    public function show(): View
    {
        return view('auth.confirm-password');
    }

    /**
     * Validate and confirm the user's password.
     *
     * Stores the timestamp in session if the password is correct.
     * Throws a validation error if the password is incorrect.
     *
     * @param  Request  $request  The incoming HTTP request containing the password.
     * @return RedirectResponse Redirects to the intended route on successful confirmation.
     *
     * @throws ValidationException If the password does not match the authenticated user's.
     */
    public function store(Request $request): RedirectResponse
    {
        if (
            ! Auth::guard('web')->validate([
                'email' => $request->user()->email,
                'password' => $request->password,
            ])
        ) {
            throw ValidationException::withMessages([
                'password' => __('auth.password'),
            ]);
        }

        $request->session()->put('auth.password_confirmed_at', time());

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
