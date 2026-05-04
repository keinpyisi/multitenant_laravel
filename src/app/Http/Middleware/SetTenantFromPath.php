<?php

namespace App\Http\Middleware;

use App\Enums\ACCESS;
use App\Enums\DISK;
use App\Enums\TenantContextKey;
use App\Http\Facades\TenantContext;
use App\Http\Traits\DBTraits;
use App\Http\Traits\UtalityTraits;
use App\Models\Base\Tenant;
use App\Models\Tenant\Back\User;
use App\Models\Tenant\Front\FrontUser;
use Carbon\Carbon;
use Closure;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware to dynamically resolve and configure tenants from the request path.
 *
 * Supports:
 * - /backend/{tenantSlug}/... and /frontend/{tenantSlug}/...
 * - Admin fallback for /backend/admin/...
 * - Schema switching, translation loading, and dynamic config
 * - Session-based user authentication for both backend and frontend users
 */
class SetTenantFromPath
{
    use DBTraits;
    use UtalityTraits;

    /**
     * Handle incoming HTTP request and resolve tenant context.
     *
     * @param  Request  $request
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        try {
            $path = $request->path();
            $segments = explode('/', $path);

            if (count($segments) >= 2 && $segments[0] === ACCESS::BACKEND->value) {
                $data = $this->handleBackendRoutes($request, $segments[1]);
                if (isset($data) && $data == 404) {
                    return response()->view('errors.404', ['tenant_name' => $segments[1]], 404);
                }
                try {
                    $this->authenticateTenantUser();
                    $this->setAuthCookie(ACCESS::BACKEND->value, $segments[1]);
                } catch (\Throwable $e) {
                    Log::warning('Backend tenant authentication failed: '.$e->getMessage());
                }
            } elseif (count($segments) >= 2 && $segments[0] === ACCESS::FRONTEND->value) {
                $this->handleFrontendRoutes($request, $segments[1]);
                try {
                    $this->authenticateFrontTenantUser();
                    $this->setAuthCookie(ACCESS::FRONTEND->value, $segments[1]);
                } catch (\Throwable $e) {
                    Log::warning('Frontend tenant authentication failed: '.$e->getMessage());
                }
            } else {
                $this->setPublicSchema($request);
            }

            $files = Arr::dot($request->allFiles()); // flatten nested arrays
            foreach ($files as $key => $file) {
                if ($file instanceof UploadedFile) {
                    if (! $file->isValid()) {
                        return $this->error_send(
                            Response::HTTP_UNPROCESSABLE_ENTITY,
                            new Exception("ファイル '{$key}' のアップロードに失敗しました。"),
                        );
                    }
                    if (($file->getSize() ?? 0) > 300 * 1024 * 1024) {
                        abort(
                            500,
                            'ファイルサイズが大きすぎます。アップロード可能なファイルサイズは、1ファイルあたり300MB以下です。',
                        );
                    }
                }
            }
            // Force HTTPS or else Cookie wont work in Alphine JS
            if (! $request->isSecure()) {
                return redirect()->secure($request->getRequestUri());
            }
            $response = $next($request);

            return $response;
        } catch (Exception $ex) {
            // ⚠️ DO NOT pass ['exception' => $ex] here — Monolog will try to stringify the full
            // exception object including $translations (hundreds of KB) and Request references,
            // which can exhaust PHP memory (OOM fatal in LineFormatter::stringify).
            Log::error('Middleware Error: '.$ex->getMessage(), [
                'file' => $ex->getFile(),
                'line' => $ex->getLine(),
                'trace' => array_slice(
                    array_map(fn ($f) => ($f['file'] ?? '?').':'.($f['line'] ?? '?').' '.($f['class'] ?? '').($f['type'] ?? '').($f['function'] ?? ''),
                        $ex->getTrace()),
                    0, 10,  // only top 10 frames
                ),
            ]);
            abort(500, 'Internal Server Error');
        } finally {
            // Clean up all tenant connections created during this request
            $this->cleanupAllTenantConnections();
            // Always disconnect the default PostgreSQL connection
            try {
                DB::disconnect('pgsql');
            } catch (Exception $e) {
                log_message('Failed to disconnect pgsql connection', ['error' => $e->getMessage()]);
            }
        }
    }

    private function setAuthCookie(string $path, string $tenant_name): void
    {
        $minutes = 15 * 24 * 60; // cookie lifetime in minutes

        // ✅ helper to queue a cookie (keeps your current flags)
        $queueCookie = function (string $cookieName, ?string $value, string $cookiePath) use ($minutes) {
            Cookie::queue(
                $cookieName,
                $value,
                $minutes,
                $cookiePath,
                null,
                app()->environment('production'),
                false, // httpOnly = false so JS can read
                false,
                'Strict',
            );
        };

        // ---------------------------------------------------------
        // ✅ TENANT BACKEND TOKEN (Auth::guard('tenants'))
        // ---------------------------------------------------------
        if (Auth::guard('tenants')->check() && ($user = auth('tenants')->user())) {
            // One token per session (no spam)
            $tokenSessionKey = 'sanctum_token_backend';
            $tokenTsKey = 'sanctum_token_backend_ts';

            // Optional: refresh token after X minutes (set null to never refresh during session)
            $refreshAfterMinutes = 60 * 24 * 7; // 7 days (pick what you want)

            $rawToken = session($tokenSessionKey);
            $ts = session($tokenTsKey);

            $shouldRefresh = false;

            if (! $rawToken) {
                $shouldRefresh = true;
            } elseif ($refreshAfterMinutes !== null) {
                try {
                    $created = $ts ? Carbon::parse($ts) : null;
                    if (! $created || now()->diffInMinutes($created) >= $refreshAfterMinutes) {
                        $shouldRefresh = true;
                    }
                } catch (Exception $e) {
                    $shouldRefresh = true;
                }
            }

            if ($shouldRefresh) {
                // ✅ DO NOT delete tokens here (no tokens()->delete()).
                // Just create one and store it in session.
                $rawToken = $user->createToken('backend-token')->plainTextToken;

                session([
                    $tokenSessionKey => $rawToken,
                    $tokenTsKey => now()->toISOString(),
                ]);
                session()->save();
            }

            $queueCookie('authToken-laravel', $rawToken, '/'.$path.'/'.$tenant_name);

            return;
        }

        // ---------------------------------------------------------
        // ✅ ADMIN API TOKEN (Auth::guard('admin_api'))
        // ---------------------------------------------------------
        if (Auth::guard('admin_api')->check() && ($admin = auth('admin_api')->user())) {
            $tokenSessionKey = 'sanctum_token_admin';
            $tokenTsKey = 'sanctum_token_admin_ts';
            $refreshAfterMinutes = 60 * 24 * 7; // 7 days

            $rawToken = session($tokenSessionKey);
            $ts = session($tokenTsKey);

            $shouldRefresh = false;

            if (! $rawToken) {
                $shouldRefresh = true;
            } elseif ($refreshAfterMinutes !== null) {
                try {
                    $created = $ts ? Carbon::parse($ts) : null;
                    if (! $created || now()->diffInMinutes($created) >= $refreshAfterMinutes) {
                        $shouldRefresh = true;
                    }
                } catch (Exception $e) {
                    $shouldRefresh = true;
                }
            }

            if ($shouldRefresh) {
                $rawToken = $admin->createToken('admin-token')->plainTextToken;

                session([
                    $tokenSessionKey => $rawToken,
                    $tokenTsKey => now()->toISOString(),
                ]);
                session()->save();
            }

            $queueCookie('authToken-laravel-admin', $rawToken, '/'.$path.'/'.$tenant_name);

            return;
        }

        // ---------------------------------------------------------
        // ✅ NOT LOGGED IN: clear cookies (but do NOT create tokens)
        // ---------------------------------------------------------
        $queueCookie('authToken-laravel', null, '/'.$path.'/'.$tenant_name);

        // Your original admin clear path
        $queueCookie('authToken-laravel-admin', null, '/'.$path.'/admin');
    }

    /**
     * Handle backend route logic including admin/tenant detection.
     *
     * @param  string  $tenantSlug
     * @return mixed
     */
    private function handleBackendRoutes(Request $request, $tenantSlug)
    {
        if ($tenantSlug === 'admin') {
            $this->setAdminConfig($request);
            if (request()->is('backend/admin/*')) {
                config(['auth.defaults.guard' => 'admin']);
            }
        } else {
            $data = $this->setTenantConfig($request, $tenantSlug);
            if ($data == 404) {
                return $data;
            }
            // Set dynamic session cookie name
            // $this->setSessionCookieName($tenantSlug);
            // Start session if not already started
            if (! $request->session()->isStarted()) {
                $request->session()->start();
            }
            if (
                ! Auth::guard('tenants')->check() &&
                ! $request->is('backend/*/login') &&
                ! $request->is('backend/*/logout') &&
                ! $request->is('backend/*/register')
            ) {
                session(['url.intended' => $request->fullUrl()]);
            }
        }
    }

    /**
     * Handle frontend route logic.
     *
     * @param  string  $tenantSlug
     * @return void
     */
    private function handleFrontendRoutes(Request $request, $tenantSlug)
    {
        if ($tenantSlug === 'admin') {
            abort(404);
        } else {
            $this->setTenantConfig($request, $tenantSlug);
            // Set dynamic session cookie name
            // $this->setSessionCookieName($tenantSlug);
            // Start session if not already started
            if (! $request->session()->isStarted()) {
                $request->session()->start();
            }
            if (
                ! Auth::guard('tenants')->check() &&
                ! $request->is('backend/*/login') &&
                ! $request->is('backend/*/logout') &&
                ! $request->is('backend/*/register')
            ) {
                session(['url.intended' => $request->fullUrl()]);
            }
        }
    }

    /**
     * Setup configuration for admin tenant.
     *
     * @return void
     */
    private function setAdminConfig(Request $request)
    {
        $request->merge(['tenant_name' => 'admin']);
        TenantContext::set(TenantContextKey::TENANT_NAME->value, 'admin');
        // Set the schema only if necessary
        $this->changeDB('common');
        $logPath = Storage::disk(DISK::LOG->value)->path('admins/logs/laravel.log');
        config([
            'logging.channels.tenant' => [
                'driver' => 'daily',
                'path' => $logPath,
                'level' => 'debug',
                'days' => 14,
            ],
        ]);

        $disk = Storage::disk(DISK::BACKEND->value);
        $basePath = 'admin/';
        // Ensure cache directory exists under storage/tenants/{tenant}/cache
        $cacheDir = $basePath.'cache';
        if (! $disk->exists($cacheDir)) {
            $disk->makeDirectory($cacheDir);
        }

        // Resolve absolute cache path
        $tenantCachePath = $disk->path($cacheDir);

        // Set dynamic cache path
        config([
            'cache.default' => env('CACHE_STORE', env('CACHE_DRIVER', 'file')),
            'cache.stores.file.path' => $tenantCachePath,
        ]);
        // Set dynamic session cookie name
        // $this->setSessionCookieName('admin');
        // Start session if not already started
        if (! $request->session()->isStarted()) {
            $request->session()->start();
        }
        if (
            ! Auth::guard('admin_web')->check() &&
            ! $request->is('backend/*/login') &&
            ! $request->is('backend/*/logout') &&
            ! $request->is('backend/*/register')
        ) {
            session(['url.intended' => $request->fullUrl()]);
        }

        // Load default translations for admin
        $locales = ['ja', 'en'];
        $translations = Cache::remember('admin:translations:v1', now()->addDays(7), function () use ($locales) {
            $translations = [];
            foreach ($locales as $locale) {
                // Load base JSON
                $jsonPath = resource_path("lang/{$locale}.json");
                $json = file_exists($jsonPath) ? json_decode(file_get_contents($jsonPath), true) : [];

                // Load base PHP (lang.php)
                $phpPath = resource_path("lang/{$locale}/lang.php");
                $php = file_exists($phpPath) ? include $phpPath : [];
                $flattenPhp = $this->flattenTranslations($php);

                $translations[$locale] = array_merge($json, $flattenPhp);
            }

            return $translations;
        });

        app()->instance('tenant.translations', $translations);
        $request->merge(['translations' => $translations]);
        TenantContext::set(TenantContextKey::TRANSLATIONS->value, $translations);
    }

    /**
     * Configure tenant-specific DB schema, cache, logging, translations.
     *
     * @param  string  $tenantSlug
     * @return int|null
     */
    private function setTenantConfig(Request $request, $tenantSlug)
    {
        $this->changeDB($tenantSlug);
        // Cache tenant lookup to reduce DB queries
        $tenant = Cache::remember("tenant:{$tenantSlug}", now()->addDays(15), function () use ($tenantSlug) {
            return Tenant::where('domain', $tenantSlug)->first(['id', 'database', 'domain']);
        });
        if (! $tenant) {
            return 404;
        }
        $layoutPath = base_path("tenant/{$tenantSlug}/layouts");
        if (is_dir($layoutPath)) {
            view()->addNamespace('tenant_custom_layout', $layoutPath);
        }
        app()->instance('tenant', $tenant);
        $request->merge(['tenant_name' => $tenantSlug]);
        $request->merge(['tenant_id' => $tenant->id]);
        TenantContext::set(TenantContextKey::TENANT_NAME->value, current_tenant());
        TenantContext::set(TenantContextKey::TENANT_ID->value, $tenant->id);
        $tenantSettingPath = $tenant->domain.'/settings';
        $bundle = $this->loadTenantSettingsBundle($tenantSlug, 15552000); // 1 day TTL -> 6 months
        $settings = $bundle['settings'] ?? [];
        $gtm = $bundle['gtm'] ?? [];
        $firebase = $bundle['firebase'] ?? [];
        // ── Legacy default for BUTTON_COLOR
        TenantContext::set(TenantContextKey::BUTTON_COLOR->value, 'bg-emerald-600');
        if (! empty($settings['tenant_color'])) {
            TenantContext::set(TenantContextKey::BUTTON_COLOR->value, $settings['tenant_color']);
        }

        // ── Direct keys (brand/status/surface etc.)
        $directMap = [
            'brand_primary' => TenantContextKey::BRAND_PRIMARY,
            'brand_accent' => TenantContextKey::BRAND_ACCENT,
            'status_success' => TenantContextKey::STATUS_SUCCESS,
            'status_warning' => TenantContextKey::STATUS_WARNING,
            'status_danger' => TenantContextKey::STATUS_DANGER,
            'status_info' => TenantContextKey::STATUS_INFO,
            'ui_surface_base' => TenantContextKey::UI_SURFACE_BASE,
            'ui_neutral_hue' => TenantContextKey::UI_NEUTRAL_HUE,
            'ui_radius' => TenantContextKey::UI_RADIUS,

            // NEW: header override
            'ui_header_bg' => TenantContextKey::UI_HEADER_BG,
        ];
        foreach ($directMap as $jsonKey => $ctxKey) {
            if (isset($settings[$jsonKey]) && $settings[$jsonKey] !== '') {
                TenantContext::set($ctxKey->value, $settings[$jsonKey]);
            }
        }

        $request->merge(['settings' => $settings]);
        $request->merge(['gtm' => $gtm]);
        $request->merge(['firebase' => $firebase]);
        TenantContext::set(TenantContextKey::SETTINGS->value, $settings);
        TenantContext::set(TenantContextKey::GTM->value, $gtm);
        TenantContext::set(TenantContextKey::FIREBASE->value, $firebase);
        TenantContext::set(TenantContextKey::BASIC_AUTH_TOGGLE->value, $settings['basic_auth'] ?? false);
        // --- New DB connection setup ---
        $this->changeDB($tenant->database);
        view()->share('tenant_name', $tenantSlug);

        $tenantLangPath = $tenant->domain.'/langs';
        $locales = ['ja', 'en'];
        $translations = Cache::remember("tenant:{$tenantSlug}:translations:v1", now()->addDays(7), function () use (
            $locales,
            $tenantLangPath,
            $tenantSlug,
        ) {
            $translations = [];

            foreach ($locales as $locale) {
                $defaultJsonPath = resource_path("lang/{$locale}.json");
                $defaultJson = file_exists($defaultJsonPath) ? json_decode(file_get_contents($defaultJsonPath), true) : [];

                $tenantJson = $this->getJsonCachedData("{$locale}.json", $tenantLangPath, DISK::SETTING->value, 15552000, $tenantSlug) ?? [];
                $mergedJson = array_merge($defaultJson, $tenantJson);

                $defaultPhpPath = resource_path("lang/{$locale}/lang.php");
                $defaultPhp = file_exists($defaultPhpPath) ? include $defaultPhpPath : [];

                $tenantPhpPath = Storage::disk(DISK::SETTING->value)->path("{$tenantLangPath}/{$locale}.php");
                $tenantPhp = file_exists($tenantPhpPath) ? include $tenantPhpPath : [];

                $mergedPhp = array_replace_recursive($defaultPhp, $tenantPhp);
                $flattenPhp = $this->flattenTranslations($mergedPhp);

                $translations[$locale] = array_merge($mergedJson, $flattenPhp);
            }

            return $translations;
        });
        app()->instance('tenant.translations', $translations);
        // Merge into request
        $request->merge(['translations' => $translations]);
        TenantContext::set(TenantContextKey::TRANSLATIONS->value, $translations);
        // 言語ファイルのパスを設定
        // $tenantTransPath = storage_path("tenants/{$tenantSlug}/langs");
        // if (!file_exists($tenantTransPath)) {
        //   mkdir($tenantTransPath, 0777, true);
        // }
        $disk = Storage::disk(DISK::SETTING->value);
        $basePath = $tenantSlug.'/';

        if (! $disk->exists($basePath.'langs')) {
            $disk->makeDirectory($basePath.'langs');
        }

        $disk = Storage::disk(DISK::BACKEND->value);
        $basePath = "{$tenantSlug}/";
        $log_disk = Storage::disk(DISK::LOG->value);
        // Ensure log directory exists
        $logDir = $basePath.'logs';
        if (! $log_disk->exists($logDir)) {
            $log_disk->makeDirectory($logDir);
        }
        $logPath = $log_disk->path("{$logDir}/laravel.log");

        // Check Global Cache Driver
        $globalDriver = env('CACHE_STORE', env('CACHE_DRIVER', 'file'));

        if ($globalDriver === 'redis') {
            // Use Redis with Tenant Prefix
            config(['cache.default' => 'redis']);

            // 1. Determine Base Prefix (use env source to avoid accumulation)
            $baseRedisPrefix = env('REDIS_PREFIX', Str::slug(env('APP_NAME', 'laravel'), '_').'_database_');
            $baseRedisPrefix = rtrim($baseRedisPrefix, ':');

            $newRedisPrefix = "{$baseRedisPrefix}:tenant:{$tenantSlug}:";

            // Set for global Redis options (System Cache)
            config(['database.redis.options.prefix' => $newRedisPrefix]);

            // \Illuminate\Support\Facades\Log::channel('cache_debug')->info("Middleware Cache Debug: Redis Prefix={$newRedisPrefix}");

            // Set for Cache Store
            // Note: Cache store often appends its own prefix to the Redis connection prefix if not careful.
            // If cache.prefix is set, Laravel cache store uses it.
            // If we want consistency, we can match them or just rely on the Redis connection prefix.
            // But Laravel Cache store usually adds `config('cache.prefix')` too.
            // Let's UPDATE cache.prefix too to be explicit.

            $originalCachePrefix = env('CACHE_PREFIX', Str::slug(env('APP_NAME', 'laravel'), '_').'_cache_');
            $originalCachePrefix = rtrim($originalCachePrefix, ':');
            $newCachePrefix = "{$originalCachePrefix}:tenant:{$tenantSlug}:";

            config(['cache.prefix' => $newCachePrefix]);
            // \Illuminate\Support\Facades\Log::channel('cache_debug')->info("Middleware Cache Debug: Cache Prefix={$newCachePrefix}");

            // ⚠️ CRITICAL: Purge resolved instances so they pick up the new config
            try {
                // Forget the cache driver so it re-resolves with new config
                app('cache')->forgetDriver('redis');

                // Disconnect Redis to force reconnection with new prefix option
                // (facade might have initialized early)
                if (app()->bound('redis')) {
                    $redis = app('redis');
                    if (method_exists($redis, 'disconnect')) {
                        $redis->disconnect();
                    }
                }
            } catch (Exception $e) {
                // ignore
                log_message('Failed to purge redis/cache driver', ['error' => $e->getMessage()]);
            }
        } else {
            // Fallback to File Cache (Original Logic)
            $disk = Storage::disk(DISK::BACKEND->value);
            $cacheDir = "{$tenantSlug}/cache";

            if (! $disk->exists($cacheDir)) {
                $disk->makeDirectory($cacheDir);
            }

            $tenantCachePath = $disk->path($cacheDir);
            config(['cache.default' => 'tenant_file']); // cheap
            config(['cache.stores.tenant_file.path' => $tenantCachePath]); // Ensure path is set dynamically

            // Also set prefix for file cache (now supported by AppServiceProvider)
            $originalCachePrefix = config('cache.prefix');
            $originalCachePrefix = rtrim($originalCachePrefix, ':');
            config(['cache.prefix' => "{$originalCachePrefix}:tenant:{$tenantSlug}:"]);

            // ⚠️ Purge driver to ensure new prefix/path is picked up
            try {
                app('cache')->forgetDriver('tenant_file');
            } catch (Exception $e) {
            }

            Cache::setDefaultDriver('tenant_file'); // cheap, no rebuilding
        }
        // Set dynamic config
        config([
            'app.tenant_translations' => $translations,
            'database.connections.tenant.search_path' => $tenant->database,
            'auth.guards.tenant.provider' => 'tenants',
            'logging.channels.tenant' => [
                'driver' => 'daily',
                'path' => $logPath,
                'level' => 'debug',
                'days' => 14,
            ],
            'queue.tenant_id' => $tenant->id,
            'queue.tenant_slug' => $tenantSlug,
            'queue.tenant_connection' => 'tenant_'.$tenant->id,
        ]);
    }

    private function tenantJsonCached(
        string $tenantSlug,
        string $relativePath,
        string $filename,
        int $ttlSeconds = 15552000,
    ): array {
        // Example:
        // $relativePath = "{$tenantSlug}/settings"
        // $filename     = "settings.json"

        // Note: Using the underlying cached data loader.
        // We can pass $tenantSlug to ensure proper cache scoping/invalidation if needed.
        return $this->getJsonCachedData($filename, $relativePath, DISK::SETTING->value, $ttlSeconds, $tenantSlug) ?? [];
    }

    private function loadTenantSettingsBundle(string $tenantSlug, int $ttlSeconds = 15552000): array
    {
        $key = "tenant:{$tenantSlug}:settings_bundle:v1";

        return Cache::remember($key, $ttlSeconds, function () use ($tenantSlug) {
            $disk = Storage::disk(DISK::SETTING->value);
            $dir = "{$tenantSlug}/settings";

            // If folder missing, return empty
            if (! $disk->exists($dir)) {
                return [];
            }

            // List JSON files in settings folder
            $files = $disk->files($dir);

            $bundle = [];
            foreach ($files as $file) {
                if (! str_ends_with($file, '.json')) {
                    continue;
                }

                // key name without extension: settings, gtm, firebase, etc.
                $name = pathinfo($file, PATHINFO_FILENAME);

                try {
                    $raw = $disk->get($file);
                    $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                    $bundle[$name] = is_array($decoded) ? $decoded : [];
                } catch (\Throwable $e) {
                    // bad JSON should not break request
                    $bundle[$name] = [];
                }
            }

            return $bundle;
        });
    }

    public function tenant_trans(string $key, array $replace = [], ?string $locale = null): string
    {
        $locale = $locale ?: app()->getLocale();

        $translations = app()->bound('tenant.translations')
          ? app('tenant.translations')
          : TenantContext::get(TenantContextKey::TRANSLATIONS->value) ?? [];

        $line = $translations[$locale][$key] ?? $key;

        foreach ($replace as $k => $v) {
            $line = str_replace(':'.$k, (string) $v, $line);
        }

        return $line;
    }

    private function flattenTranslations(array $translations, string $prefix = ''): array
    {
        $result = [];

        foreach ($translations as $key => $value) {
            $fullKey = $prefix === '' ? $key : "{$prefix}.{$key}";

            if (is_array($value)) {
                $result += $this->flattenTranslations($value, $fullKey);
            } else {
                $result[$fullKey] = $value;
            }
        }

        return $result;
    }

    /**
     * Set fallback public schema.
     *
     * @return void
     */
    private function setPublicSchema(Request $request)
    {
        $request->merge(['tenant_name' => 'admin']);
        TenantContext::set(TenantContextKey::TENANT_NAME->value, 'admin');
        $this->changeDB('common');
    }

    /**
     * Authenticates backend tenant user via session and login.
     *
     * @return void
     */
    private function authenticateTenantUser()
    {
        try {
            if (! request()->hasSession()) {
                return;
            }
            $userId = session('tenant_user_id');
            $tenant = TenantContext::get(TenantContextKey::TENANT_NAME->value, 'admin');
            if ($userId && ! Auth::guard('tenants')->check()) {
                $key = "tenant:{$tenant}:tenant_user:{$userId}";

                // Use cache to prevent frequent database lookups
                $user = Cache::remember($key, now()->addDays(10), function () use ($userId) {
                    return User::find($userId, ['id', 'user_name', 'email', 'login_id', 'remember_token']); // Load only required fields
                });

                if ($user) {
                    Auth::guard('tenants')->login($user);
                    session()->put('tenant_user_id', $user->id);
                    session()->save(); // Ensure session is updated
                }
            }
        } catch (\Throwable $e) {
            Log::debug('authenticateTenantUser suppressed error: '.$e->getMessage());
        }
    }

    /**
     * Authenticates frontend tenant user via session and login.
     *
     * @return void
     */
    private function authenticateFrontTenantUser()
    {
        try {
            if (! request()->hasSession()) {
                return;
            }
            $userId = session('front_tenant_user_id');

            if ($userId && ! Auth::guard('tenants_front')->check()) {
                // Use cache to prevent frequent database lookups
                $user = Cache::remember("front_tenant_user:{$userId}", now()->addMinutes(10), function () use ($userId) {
                    return FrontUser::find($userId, [
                        'id',
                        'user_name',
                        'email',
                        'login_id',
                        'remember_token',
                    ]); // Load only required fields
                });

                if ($user) {
                    Auth::guard('tenants_front')->login($user);
                    session()->save(); // Ensure session is updated
                }
            }
        } catch (\Throwable $e) {
            Log::debug('authenticateFrontTenantUser suppressed error: '.$e->getMessage());
        }
    }

    // private function setSessionCookieName(string $tenantSlug): void
    // {
    //   $safeTenantSlug = preg_replace('/[^a-z0-9_\-]/i', '_', $tenantSlug);
    //   $cookieName = 'laravel_' . strtolower($safeTenantSlug) . '_session';
    //   $sessionPath = Storage::disk(DISK::BACKEND->value)->path("{$tenantSlug}/sessions");

    //   // Ensure directory exists
    //   if (!Storage::disk(DISK::BACKEND->value)->exists("{$tenantSlug}/sessions")) {
    //     Storage::disk(DISK::BACKEND->value)->makeDirectory("{$tenantSlug}/sessions");
    //   }
    //   config([
    //     'session.files' => $sessionPath, // Path to store session files
    //     'session.cookie' => $cookieName, // Unique session cookie per tenant
    //     'session.lifetime' => 120, // 120 minutes = 2 hours
    //     'session.expire_on_close' => false,
    //   ]);
    // }
}
