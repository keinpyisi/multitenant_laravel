<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Class AuthenticatedSessionController
 *
 * Manages user authentication sessions, including login and logout functionality.
 */
class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login form.
     *
     * @return View The login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming login request and authenticate the user.
     *
     * @param  LoginRequest  $request  The validated login request.
     * @return RedirectResponse Redirects to the intended page or dashboard on success.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Log the user out and destroy the authenticated session.
     *
     * @param  Request  $request  The current HTTP request instance.
     * @return RedirectResponse Redirects to the home page after logout.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
