<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TrackUserActivity
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {

        // if (Auth::guard('sanctum')->check()) {
        //     $user = Auth::guard('sanctum')->user();
        //     // Throttling: Update at most once per minute
        //     $lastActivity = $user->last_activity_at;
        //     if (! $lastActivity || $lastActivity->diffInMinutes(now()) >= 1) {
        //         $user->timestamps = false; // Prevent updating updated_at
        //         $user->last_activity_at = now();
        //         $user->save();
        //     }
        // }

        return $next($request);
    }
}
