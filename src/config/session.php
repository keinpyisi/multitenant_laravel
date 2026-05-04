<?php

/**
 * Session Configuration
 *
 * This configuration file defines how session data is stored and handled across the application.
 * Laravel supports several session backends including file, cookie, database, Redis, and more.
 *
 * @property string $driver Session driver to use (e.g., file, database, redis).
 * @property int $lifetime Duration (in minutes) before the session expires.
 * @property bool $expire_on_close Whether the session should expire when the browser closes.
 * @property bool $encrypt Whether to encrypt session data.
 * @property string $files File path for storing session files (used with "file" driver).
 * @property string $connection Database connection to use (used with "database" driver).
 * @property string $table Table name for database session storage.
 * @property string $store Cache store name (if applicable, e.g., Redis).
 * @property array $lottery Probability [chance, out of] to clean up old sessions.
 * @property string $cookie Name of the session cookie.
 * @property string $path Path for which the session cookie is available.
 * @property string $domain Cookie domain (usually set via .env).
 * @property bool $secure Whether to send cookies only over HTTPS.
 * @property bool $http_only Whether cookies are accessible only via HTTP (not JavaScript).
 * @property string $same_site Controls cross-site request behavior (lax, strict, none).
 * @property bool $partitioned Enables CHIPS/partitioned cookies (for modern privacy specs).
 *
 * @see https://laravel.com/docs/session
 */

return [
    'driver' => env('SESSION_DRIVER', 'file'),
    'lifetime' => env('SESSION_LIFETIME', 21600), // 15 days
    'expire_on_close' => false,
    'encrypt' => true,
    'files' => storage_path('framework/sessions'),
    'connection' => env('SESSION_CONNECTION', 'session_pgsql'),
    'table' => 'sessions',
    'store' => env('SESSION_STORE'),
    'lottery' => [2, 100],
    'cookie' => env('SESSION_COOKIE', 'laravel_tenant_session'),
    'path' => '/',
    'domain' => env('SESSION_DOMAIN'),
    'secure' => env('SESSION_SECURE_COOKIE', false),
    'http_only' => true,
    'same_site' => 'lax',
    'partitioned' => false,
];
