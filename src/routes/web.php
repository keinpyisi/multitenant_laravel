<?php

/**
 * Web Routes
 *
 * This file defines all web-accessible routes for the Laravel application.
 * These routes are loaded by the RouteServiceProvider within a group that
 * contains the "web" middleware group.
 *
 * Route Definitions:
 * - `/`:
 *   Displays a welcome view with cached tenant data.
 *
 * - `/tenant/logo/{domain}/{file}`:
 *   Serves tenant-specific logo files stored on a designated disk.
 *   Returns 404 if the file does not exist.
 *
 * - `/broadcasting/auth`:
 *   Manually authorizes private broadcasting channels using Laravel Reverb.
 *   Validates that the authenticated user matches the channel naming format.
 *   Signs and returns auth response manually using HMAC SHA-256.
 *
 * Middleware:
 * - `web`, `start.session`: Applies session and CSRF protection.
 * - `tenant.broadcast`: Ensures tenant-aware context for broadcast auth.
 *
 * Notes:
 * - Uses `Storage` for logo file access.
 * - Uses `Auth` to check broadcasting user identity.
 * - Requires Reverb credentials in `config/broadcasting.php`.
 *
 * @see Route
 */

use App\Enums\DISK;
use App\Http\Controllers\Tenant\Back\Webhook\TeamsController;
use App\Http\Middleware\StartSession;
use App\Models\Base\Tenant;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', function () {
    // $tenants = Cache::remember('tenant:admins', now()->addDays(15), function () {
    //   return Tenant::select(['id', 'database', 'domain', 'logo'])
    //     ->where('del_flag', Tenant::STATUS_ACTIVE)
    //     ->get();
    // });
    // return view('welcome', compact('tenants'));
});

Route::get('/tenant/logo/{domain}/{file}', function ($domain, $file) {
    $path = "{$domain}/logo/{$file}";
    if (Storage::disk(DISK::BACKEND->value)->exists($path)) {
        // Get the full path of the file from the 'tenant' disk
        $fullPath = Storage::disk(DISK::BACKEND->value)->path($path);

        // Return the file as a response
        return response()->file($fullPath);
    } else {
        // Handle file not found case
        $notFound = Storage::disk(DISK::PRIVATE->value)->path('/img/404.jpg');

        // Return the file as a response
        return response()->file($notFound);
    }
})->name('tenant.logo');

Route::get('/tenant/{file_path}', function ($file_path) {
    // 1. Check for S3 stored files (s3::{path})
    if (str_starts_with($file_path, 's3::')) {
        // Extract the actual S3 path
        $s3Path = substr($file_path, 4); // Remove 's3::' prefix

        // Redirect to S3 URL
        $s3Url = Storage::disk('s3')->url($s3Path);

        return redirect($s3Url);
    }

    // 2. Check for DB stored files (db:{id}/{filename}) — product images and dl_file (e.g. PDF)
    if (str_starts_with($file_path, 'db:')) {
        // Extract ID and optional filename (db:3965/2289_20260309111857_D711cC.pdf -> id=3965, filename=...)
        $parts = explode('/', substr($file_path, 3), 2);
        $id = $parts[0] ?? null;
        $filename = $parts[1] ?? null;

        if ($id !== null && $id !== '') {
            try {
                $file = DB::connection('tenant_images')
                    ->table('tenant_files')
                    ->where('id', $id)
                    ->first();

                if ($file && isset($file->data) && $file->data !== '' && $file->data !== null) {
                    $isImage = false;
                    $isPlaceholder = false;
                    $mime = $file->mime_type ?? 'application/octet-stream';

                    if (str_starts_with((string) $mime, 'image/')) {
                        $isImage = true;
                        $info = @getimagesizefromstring($file->data);
                        if ($info && $info[0] <= 1 && $info[1] <= 1) {
                            $isPlaceholder = true;
                        }
                    }

                    if (! $isImage || ! $isPlaceholder) {
                        $etag = md5($file->id.($file->updated_at ?? $file->created_at ?? ''));
                        $request = request();
                        if ($request->getETags() && in_array("\"$etag\"", $request->getETags())) {
                            return response('', 304);
                        }

                        $headers = [
                            'Content-Type' => $mime,
                            'Content-Length' => (string) ($file->size ?? strlen($file->data)),
                            'Cache-Control' => 'public, max-age=31536000',
                            'ETag' => "\"$etag\"",
                        ];
                        if ($filename !== null && $filename !== '') {
                            $headers['Content-Disposition'] = 'inline; filename="'.str_replace('"', '\\"', basename($filename)).'"';
                        }

                        return response($file->data, 200, $headers);
                    }
                }
            } catch (Throwable $e) {
                // Ignore DB errors and fall through to 404
            }
        }
    }

    // 3. Check for Standard Storage files
    if (Storage::disk(DISK::BACKEND->value)->exists($file_path)) {
        $fullPath = Storage::disk(DISK::BACKEND->value)->path($file_path);

        return response()->file($fullPath);
    }

    // 4. Fallback / 404
    $notFound = Storage::disk(DISK::PRIVATE->value)->path('/img/404.jpg');

    return response()->file($notFound);
})
    ->where('file_path', '.*')
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])
    ->name('tenant.image');

// Route::get('/phpinfo', function () {
//   phpinfo();
// });
Route::post('/broadcasting/auth', function (Request $request) {
    $user = Auth::guard('tenants')->user();
    $channelName = $request->input('channel_name');
    $socketId = $request->input('socket_id');

    // Log::info(' Manual broadcast auth hit', [
    //     'user_id' => optional($user)->id,
    //     'channel_name' => $channelName,
    //     'socket_id' => $socketId,
    // ]);

    if (! $user) {
        return response()->json(['error' => 'Unauthorized'], 403);
    }

    if (preg_match('/^private-delivery\.(.+?)\.(\d+)$/', $channelName, $matches)) {
        $tenant = $matches[1];
        $userId = $matches[2];

        if ((string) $user->id !== (string) $userId) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $userInfo = [
            'user_id' => $user->id,
            'user_info' => [
                'tenant' => $tenant,
            ],
        ];

        $channelData = json_encode($userInfo);

        //  Sign manually
        $key = config('broadcasting.connections.reverb.key');
        $secret = config('broadcasting.connections.reverb.secret');

        if (! $key || ! $secret) {
            return response()->json(['error' => 'Missing key/secret'], 500);
        }

        $stringToSign = "{$socketId}:{$channelName}:{$channelData}";
        $signature = hash_hmac('sha256', $stringToSign, $secret);

        return response()->json([
            'auth' => "{$key}:{$signature}",
            'channel_data' => $channelData,
        ]);
    }

    return response()->json(['error' => 'Invalid channel format'], 403);
})->middleware(['web', 'start.session', 'tenant.broadcast']);

// TEAMSのOAUTH用　仕様によって必要じゃないかも
// Route::get('/teams/oauth/login', [TeamsController::class, 'login'])->name('teams.oauth.login');
require __DIR__.'/auth.php';
