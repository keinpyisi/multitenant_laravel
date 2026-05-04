<?php

/**
 * Laravel Authentication Routes
 *
 * This route file handles user authentication, password reset, and email verification.
 * It is intended to be included from the `RouteServiceProvider` and used for web-based UI auth flows.
 *
 * Route Groups:
 * - Guest Middleware Group:
 *     - Register: `GET|POST /register`
 *     - Login: `GET|POST /login`
 *     - Forgot Password: `GET /forgot-password`, `POST /forgot-password`
 *     - Reset Password: `GET /reset-password/{token}`, `POST /reset-password`
 *
 * - Auth Middleware Group:
 *     - Email Verification Notice: `GET /verify-email`
 *     - Verify Email: `GET /verify-email/{id}/{hash}`
 *     - Send Verification Email: `POST /email/verification-notification`
 *     - Confirm Password: `GET|POST /confirm-password`
 *     - Update Password: `PUT /password`
 *     - Logout: `POST /logout`
 *
 * Middleware Used:
 * - `guest`: For unauthenticated user access
 * - `auth`: For authenticated user access
 * - `signed`: For signed URLs (e.g., email verification)
 * - `throttle`: Rate limiting for sensitive routes
 */

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');

    Route::post('register', [RegisteredUserController::class, 'store']);

    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
