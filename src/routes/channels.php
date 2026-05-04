<?php

use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;

/**
 * Broadcast Channels Registration
 *
 * This file is used to define all channel authorization callbacks used by Laravel Broadcasting.
 * These channels are registered for WebSocket broadcasting using Laravel Echo or Reverb.
 *
 * Channel Pattern:
 * - `{any}`: A wildcard fallback channel match for all broadcasting requests.
 *
 * Behavior:
 * - Logs every matched channel access attempt for debugging or audit purposes.
 * - Always returns `true`, authorizing access to all channels unconditionally.
 *
 * Middleware Notes:
 * - Authorization logic should be tightened in production to avoid open access.
 * - Use `optional($user)->id` to safely log user ID even if unauthenticated.
 *
 * @see https://laravel.com/docs/broadcasting#authorizing-channels
 */
Broadcast::channel('{any}', function ($user = null) {
    Log::info('Fallback matched!', [
        'user_id' => optional($user)->id,
        'channel' => request('channel_name'),
    ]);

    return true;
})->where('any', '.*');
