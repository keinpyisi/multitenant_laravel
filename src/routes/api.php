<?php

/**
 * Laravel API Routes
 *
 * This file is used to register stateless API routes for the application.
 * All routes defined here are automatically assigned the "api" middleware group.
 *
 * Features:
 * - Ideal for RESTful APIs consumed by external clients or frontend apps.
 * - Stateless by default (uses token-based authentication like Sanctum or Passport).
 *
 * Notes:
 * - Uncommented examples show usage with Laravel Sanctum for authenticated user endpoints.
 * - Custom test endpoints can be added for API health checks or version pings.
 *
 * Example Routes:
 * - GET /api/user — Returns authenticated user data (requires 'auth:sanctum').
 * - GET /api/test — Returns simple test response.
 */
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Route::get('/user', function (Request $request) {
//     return $request->user();
// })->middleware('auth:sanctum');

// Route::get('/test',  function (Request $request) {
//     return "ETS";
// });
// routes/web.php (if behind session guard)
