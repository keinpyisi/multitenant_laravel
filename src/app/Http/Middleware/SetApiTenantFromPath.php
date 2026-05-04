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
use Closure;
use Exception;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Middleware for multi-tenant path-based resolution and dynamic schema setup.
 *
 * Responsibilities:
 * - Extract tenant slug from API path (`/backend/{slug}/`, `/frontend/{slug}/`)
 * - Switch schema, cache settings, translations, GTM/Firebase config
 * - Authenticate users from session for backend/frontend guards
 * - Set logging paths and queue configuration
 * - Register tenant-specific translator
 *
 * Example paths:
 * - /api/backend/ascon/products -> resolves tenant 'ascon', sets DB schema
 * - /api/frontend/ascon/products -> resolves frontend tenant
 */
class SetApiTenantFromPath
{
    use DBTraits;
    use UtalityTraits;

    /**
     * Entry point for processing incoming requests.
     * Parses the request path to determine tenant context, sets schema,
     * loads settings, authenticates tenant users, and enriches request data.
     *
     * @param  Request  $request
     * @param  Closure(Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @return \Symfony\Component\HttpFoundation\Response
     *
     * @throws AuthenticationException
     */
    public function handle($request, Closure $next)
    {
        try {
            $path = $request->path();
            $segments = explode('/', $path);
            if (count($segments) >= 3 && $segments[1] === ACCESS::BACKEND->value) {
                $auth = $this->handleBackendRoutes($request, $segments[2]);
                if ($auth == false) {
                    return $this->error_send(Response::HTTP_UNAUTHORIZED, new AuthenticationException('トークン期限切れ'));
                }
                $this->authenticateTenantUser();
            } elseif (count($segments) >= 2 && $segments[1] === ACCESS::FRONTEND->value) {
                $auth = $this->handleFrontendRoutes($request, $segments[2]);
                if ($auth == false) {
                    return $this->error_send(Response::HTTP_UNAUTHORIZED, new AuthenticationException('トークン期限切れ'));
                }
                $this->authenticateFrontTenantUser();
            } else {
                $this->setPublicSchema($request);
            }
            $user = Auth::guard('sanctum')->user();
            if ($user) {
                TenantContext::set(TenantContextKey::USER_ID->value, $user->id ?? null);
                $request->merge(['user_id' => $user->id ?? null]);
            } else {
                TenantContext::set(TenantContextKey::USER_ID->value, null);
                $request->merge(['user_id' => null]);
            }
            // ---- FILE SIZE GUARD (deep) ----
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
                        return $this->error_send(
                            Response::HTTP_REQUEST_ENTITY_TOO_LARGE, // 413
                            new Exception(
                                'ファイルサイズが大きすぎます。アップロード可能なファイルサイズは、1ファイルあたり300MB以下です。',
                            ),
                        );
                    }
                }
            }
            $response = $next($request);

            return $response;
        } catch (Exception $ex) {
            // ⚠️ DO NOT pass ['exception' => $ex] — Monolog will try to stringify the full
            // exception object (including $translations + Request references) → OOM fatal.
            Log::error('Middleware Error: '.$ex->getMessage(), [
                'file' => $ex->getFile(),
                'line' => $ex->getLine(),
                'trace' => array_slice(
                    array_map(fn ($f) => ($f['file'] ?? '?').':'.($f['line'] ?? '?').' '.($f['class'] ?? '').($f['type'] ?? '').($f['function'] ?? ''),
                        $ex->getTrace()),
                    0, 10,
                ),
            ]);

            return $this->error_send(Response::HTTP_INTERNAL_SERVER_ERROR, $ex);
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

    /**
     * Handle backend route logic including admin/tenant detection.
     *
     * @param  string  $tenantSlug
     * @return mixed
     */
    private function handleBackendRoutes(Request $request, $tenantSlug)
    {
        if ($tenantSlug === 'admin') {
            return $this->setAdminConfig($request);
        } else {
            return $this->setTenantConfig($request, $tenantSlug);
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
            return $this->setTenantConfig($request, $tenantSlug);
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

        $this->changeDB('common');
        // $token = PersonalAccessToken::findToken($request->bearerToken());

        // if (!$token || ($token->expires_at && now()->gt($token->expires_at))) {
        //   return false;
        // }

        // Ensure admin log folder exists inside tenant disk
        $disk = Storage::disk(DISK::LOG->value);
        $relativeLogFolder = 'admins/logs';

        if (! $disk->exists($relativeLogFolder)) {
            $disk->makeDirectory($relativeLogFolder);
        }

        $logPath = $disk->path('admins/logs/laravel.log');

        // Set the logging configuration
        config([
            'logging.channels.tenant' => [
                'driver' => 'daily',
                'path' => $logPath,
                'level' => 'debug',
                'days' => 14,
            ],
        ]);

        return true;
    }

    /**
     * Sets tenant-specific configuration including:
     * - DB schema
     * - Logging paths
     * - Queue identifiers
     * - Settings (GTM, Firebase, translations)
     *
     * Caches frequently accessed tenant data and merges into request.
     *
     * @param  string  $tenantSlug
     * @return bool
     */
    private function setTenantConfig(Request $request, $tenantSlug)
    {
        // Cache tenant lookup to reduce DB queries
        $tenant = Cache::remember("tenant:{$tenantSlug}", now()->addDays(15), function () use ($tenantSlug) {
            return Tenant::where('domain', $tenantSlug)->first(['id', 'database', 'domain']);
        });
        if (! $tenant) {
            abort(404, 'Tenant Not Found');
        }

        $request->merge(['tenant_name' => $tenantSlug]);
        $request->merge(['tenant_id' => $tenant->id]);
        app()->instance('tenant', $tenant);
        TenantContext::set(TenantContextKey::TENANT_NAME->value, current_tenant());
        TenantContext::set(TenantContextKey::TENANT_ID->value, $tenant->id);
        $tenantSettingPath = $tenant->domain.'/settings';
        $settings = $this->getJsonCachedData('settings.json', $tenantSettingPath, DISK::SETTING->value, 15552000, $tenantSlug) ?? [];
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
        TenantContext::set(TenantContextKey::BASIC_AUTH_TOGGLE->value, $settings['basic_auth'] ?? false);
        TenantContext::set(TenantContextKey::SETTINGS->value, $settings);
        $this->changeDB($tenant->database);

        view()->share('tenant_name', $tenantSlug);

        // テナント固有の言語ファイルのパスを設定
        $tenantLangPath = $tenant->domain.'/langs';
        $availableLocales = ['ja', 'en'];
        $translations = [];

        foreach ($availableLocales as $locale) {
            $langFile = $locale.'.json';

            // 1. Load Laravel default JSON translations
            $defaultPath = resource_path("lang/{$langFile}");
            $defaultTranslations = file_exists($defaultPath) ? json_decode(file_get_contents($defaultPath), true) : [];

            // 2. Load tenant-specific JSON (via your existing helper)
            $tenantTranslations = $this->getJsonCachedData($langFile, $tenantLangPath, DISK::SETTING->value, 15552000, $tenantSlug) ?? [];

            // 3. Merge tenant translations OVER default ones
            $translations[$locale] = array_merge($defaultTranslations, $tenantTranslations);
        }

        // Merge into request
        $request->merge(['translations' => $translations]);
        TenantContext::set(TenantContextKey::TRANSLATIONS->value, $translations);
        app()->instance('tenant.translations', $translations);

        // 言語ファイルのパスを設定
        // $tenantTransPath = storage_path("tenants/{$tenantSlug}/langs");
        // if (!file_exists($tenantTransPath) || !is_dir($tenantTransPath)) {
        //   mkdir($tenantTransPath, 0777, true);
        // }
        $disk = Storage::disk(DISK::SETTING->value);
        $basePath = $tenantSlug.'/';

        if (! $disk->exists($basePath.'langs')) {
            $disk->makeDirectory($basePath.'langs');
        }

        $back_disk = Storage::disk(DISK::LOG->value);
        $logRelativePath = "{$tenantSlug}/logs";

        // Ensure log directory exists
        if (! $back_disk->exists($logRelativePath)) {
            $back_disk->makeDirectory($logRelativePath);
        }

        // Get absolute log file path
        $logFilePath = $back_disk->path("{$logRelativePath}/laravel.log");

        // Apply tenant-specific config
        config([
            'database.connections.tenant.search_path' => $tenant->database,
            'auth.guards.tenant.provider' => 'tenants',
            'logging.channels.tenant' => [
                'driver' => 'daily',
                'path' => $logFilePath,
                'level' => 'debug',
                'days' => 14,
            ],
            'queue.tenant_id' => $tenant->id,
            'queue.tenant_slug' => $tenantSlug,
            'queue.tenant_connection' => 'tenant_'.$tenant->id,
        ]);
        // $token = PersonalAccessToken::findToken($request->bearerToken());
        // if (!$token || ($token->expires_at && now()->gt($token->expires_at))) {
        //   //return $this->error_send(Response::HTTP_UNAUTHORIZED, new AuthenticationException('トークン期限切れ'));
        //   return true;
        // }
        // Resolve the absolute path to use in config
        $tenantCachePath = $disk->path($basePath.'cache');

        // Check Global Cache Driver
        $globalDriver = env('CACHE_STORE', env('CACHE_DRIVER', 'file'));

        if ($globalDriver === 'redis') {
            // Use Redis with Tenant Prefix
            config(['cache.default' => 'redis']);
            $originalPrefix = config('cache.prefix');
            // Ensure we don't double colon
            $originalPrefix = rtrim($originalPrefix, ':');
            config(['cache.prefix' => "{$originalPrefix}:tenant:{$tenantSlug}:"]);
        } else {
            // Fallback to File Cache (Original Logic)
            $disk = Storage::disk(DISK::BACKEND->value); // 'tenant'
            $cacheDir = "{$tenantSlug}/cache";

            if (! $disk->exists($cacheDir)) {
                $disk->makeDirectory($cacheDir);
            }

            $tenantCachePath = $disk->path($cacheDir);
            config(['cache.default' => 'tenant_file']); // cheap
            config(['cache.stores.tenant_file.path' => $tenantCachePath]); // Ensure path is set dynamically
            Cache::setDefaultDriver('tenant_file'); // cheap, no rebuilding
        }
        // カスタム翻訳ローダーを登録
        $this->registerTenantTranslator($translations, $tenantSlug);

        return true;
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
        // Avoid redundant DB query
        $this->changeDB('common');
    }

    /**
     * Authenticates the backend tenant user from session.
     *
     * Uses cache for user model loading and logs in using 'tenants' guard.
     */
    private function authenticateTenantUser()
    {
        $userId = session('tenant_user_id');
        $tenant = TenantContext::get(TenantContextKey::TENANT_NAME->value, 'admin');
        if ($userId && ! Auth::guard('tenants')->check()) {
            $key = "tenant:{$tenant}:tenant_user:{$userId}";
            // Use cache to prevent frequent database lookups
            $user = Cache::remember($key, now()->addDays(10), function () use ($userId) {
                return User::find($userId, ['id', 'name', 'email', 'remember_token']); // Load only required fields
            });

            if ($user) {
                Auth::guard('tenants')->login($user);
                session()->save(); // Ensure session is updated
            }
        }
    }

    /**
     * Authenticates the frontend tenant user from session.
     *
     * Uses cache for user model loading and logs in using 'tenants_front' guard.
     */
    private function authenticateFrontTenantUser()
    {
        $userId = session('front_tenant_user_id');

        if ($userId && ! Auth::guard('tenants_front')->check()) {
            // Use cache to prevent frequent database lookups
            $user = Cache::remember("front_tenant_user:{$userId}", now()->addMinutes(10), function () use ($userId) {
                return FrontUser::find($userId, ['id', 'name', 'email', 'login_id', 'remember_token']); // Load only required fields
            });

            if ($user) {
                Auth::guard('tenants_front')->login($user);
                session()->save(); // Ensure session is updated
            }
        }
    }

    /**
     * Registers tenant-specific translations as temporary JSON files.
     *
     * Used to override default Laravel JSON translation via custom `translator` binding.
     */
    private function registerTenantTranslator(array $translations, string $tenantDomain)
    {
        app()->extend('translator', function ($translator, $app) use ($translations, $tenantDomain) {
            $loader = $translator->getLoader();
            // Use BACKEND disk (storage/tenants/...) instead of SETTING disk (tenant/...)
            // to avoid overwriting the source of truth files.
            $disk = Storage::disk(DISK::BACKEND->value);
            $safeTenant = preg_replace('/[^A-Za-z0-9._-]/', '_', $tenantDomain);

            // Store compiled/merged langs in a cache directory, not the source directory
            $base = rtrim($safeTenant, '/').'/cache/langs';

            // Ensure directory exists
            if (! $disk->exists($base)) {
                $disk->makeDirectory($base);
            }

            $dirs = [];

            foreach ($translations as $locale => $lines) {
                if (empty($lines)) {
                    continue;
                }

                // 1) JSON encode with strict checks
                try {
                    $json = json_encode($lines, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                } catch (Exception $e) {
                    Log::warning('Skip invalid translation payload', ['locale' => $locale, 'error' => $e->getMessage()]);

                    continue;
                }

                $relative = "{$base}/{$locale}.json";
                $localPath = $disk->path($relative);

                // 2) Atomic write: write to tmp then rename (rename is atomic on same FS)
                $tmp = $localPath.'.tmp';
                if (! is_dir(dirname($localPath))) {
                    @mkdir(dirname($localPath), 0775, true);
                }

                if (file_put_contents($tmp, $json, LOCK_EX) === false) {
                    Log::error('Failed writing tenant lang tmp file', ['path' => $tmp]);
                    @unlink($tmp);

                    continue;
                }

                // 3) Sanity check before swap (paranoia)
                try {
                    json_decode($json, true, 512, JSON_THROW_ON_ERROR);
                } catch (Exception $e) {
                    Log::warning('JSON invalid after encode? Skipping swap', ['locale' => $locale, 'error' => $e->getMessage()]);
                    @unlink($tmp);

                    continue;
                }

                // Atomic swap
                @rename($tmp, $localPath);

                $dirs[dirname($localPath)] = true; // de-dup per directory
            }

            // 4) Register each directory once
            foreach (array_keys($dirs) as $dir) {
                $loader->addJsonPath($dir);
            }

            return $translator;
        });
    }
}
