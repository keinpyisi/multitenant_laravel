<?php

namespace App\Providers;

use App\Console\Commands\System\LinkTenantStorageCommand;
use App\Health\Checks\HttpLatencyCheck;
use App\Health\Checks\QueryLatencyCheck;
use App\Health\Checks\RedisLatencyCheck;
use App\Http\Support\TenantContext;
use App\Http\Traits\FileBindingTraits;
use App\Models\Base\Tenant;
use App\Models\Tenant\Back\Category;
use App\Models\Tenant\Back\ExpenseCategory;
use App\Models\Tenant\Back\ExpensesOrder;
use App\Models\Tenant\Back\Product;
use App\Models\Tenant\Back\ProductMainCategory;
use App\Models\Tenant\Back\User;
use App\Models\Tenant\Front\FrontUser;
use App\Support\ExceptionHandler;
use App\Support\FileIOBenchmark;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\Repository;
use Illuminate\Console\Command;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\ViewErrorBag;
use Laravel\Pail\PailServiceProvider;
use Spatie\CpuLoadHealthCheck\CpuLoadCheck;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\DatabaseConnectionCountCheck;
use Spatie\Health\Checks\Checks\DebugModeCheck;
use Spatie\Health\Checks\Checks\EnvironmentCheck;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Checks\Checks\RedisMemoryUsageCheck;
use Spatie\Health\Checks\Checks\ScheduleCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Facades\Health;
use Spatie\SecurityAdvisoriesHealthCheck\SecurityAdvisoriesCheck;

/**
 * AppServiceProvider
 *
 * Registers and bootstraps services for the application.
 * Handles dependency injection, multi-tenant bindings, custom Blade directives,
 * logging, model events, and Vite/Date configurations.
 */
class AppServiceProvider extends ServiceProvider
{
    use FileBindingTraits;

    /**
     * Register any application services.
     *
     * This method binds interfaces to concrete classes and sets up the service container.
     * Also registers local-only packages like Debugbar.
     */
    public function register(): void
    {
        $this->app->singleton(EncryptCookies::class, function ($app) {
            $middleware = new EncryptCookies($app->make(Encrypter::class));
            $middleware->disableFor('authToken-laravel'); // :contentReference[oaicite:4]{index=4}
            $middleware->disableFor('authToken-laravel-admin');

            return $middleware;
        });
        if ($this->app->runningInConsole()) {
            $commandFiles = glob(app_path('Console/Commands/**/*.php'));
            foreach ($commandFiles as $file) {
                $class = str_replace([app_path(), '/', '.php'], ['App', '\\', ''], $file);
                if (
                    class_exists($class) &&
                    is_subclass_of($class, Command::class) &&
                    ! (new \ReflectionClass($class))->isAbstract()
                ) {
                    $this->commands([$class]);
                }
            }
        }

        $this->app->singleton(\Illuminate\Contracts\Debug\ExceptionHandler::class, ExceptionHandler::class);
        $this->app->singleton('tenant', function () {
            return null; // It will be overridden at runtime in Middleware
        });
        $this->app->singleton('tenant.context', function () {
            return new TenantContext;
        });
        View::composer('*', function ($view) {
            if (! session()->has('errors')) {
                session()->flash('errors', new ViewErrorBag);
            }
        });

        $bindings = $this->getBindings();

        foreach ($bindings as $abstract => $dependencies) {
            if (interface_exists($abstract)) {
                // Direct binding for interfaces (usually to concrete converter classes)
                $this->app->bind($abstract, fn ($app) => $app->make($dependencies[0]));
            } else {
                // Binding for service classes with dependencies (like repositories)
                $this->app->bind($abstract, function ($app) use ($dependencies, $abstract) {
                    $resolvedDependencies = array_map(fn ($dep) => $app->make($dep), $dependencies);

                    return new $abstract(...$resolvedDependencies);
                });
            }
        }

        if (App::isLocal()) {
            if (class_exists('\Barryvdh\Debugbar\ServiceProvider')) {
                $this->app->register('\Barryvdh\Debugbar\ServiceProvider');
            }
            if (class_exists(PailServiceProvider::class)) {
                $this->app->register(PailServiceProvider::class);
            }
        }
        $this->healthCheck();
        //
    }

    /**
     * Bootstrap any application services.
     *
     * Sets up date configuration, model events, custom Blade directives,
     * command bindings, and multi-guard authentication via session.
     */
    public function boot(): void
    {
        Cache::extend('tenant_file', function ($app, array $config = []) {
            // tenant is set by middleware (app()->instance('tenant', $tenant))
            $tenantSlug = 'public';

            $tenant = $app->bound('tenant') ? $app->make('tenant') : null;
            if ($tenant && ! empty($tenant->domain)) {
                $tenantSlug = $tenant->domain;
            }

            $path = storage_path("tenants/{$tenantSlug}/cache");
            if (! is_dir($path)) {
                @mkdir($path, 0775, true);
            }

            // Get prefix from config (defaulting to cache.prefix if not in store config)
            $prefix = $config['prefix'] ?? config('cache.prefix');

            $store = new FileStore(new Filesystem, $path, null);

            return new Repository($store, $config);
        });
        $this->configureCommands();
        $this->configureDates();
        $this->configureModels();
        $this->registerGlobalModelCacheFlush();
        $this->configureVite();
        Validator::extend('row_distinct', function ($attribute, $value, $parameters, $validator) {
            // param: group name e.g. 'category_name' / 'store_group'
            $group = $parameters[0] ?? null;
            if (! $group) {
                return true;
            }

            // normalize
            $norm = function ($v) {
                if ($v === null) {
                    return null;
                }
                $v = trim((string) $v);
                if ($v === '') {
                    return '';
                }

                return mb_strtolower(mb_convert_kana($v, 'asKV'));
            };

            // Ignore empty
            $current = $norm($value);
            if ($current === null || $current === '') {
                return true;
            }

            // scan this row (validator data) for same-group duplicates
            $data = $validator->getData();
            $seen = [];
            foreach ($data as $key => $val) {
                // match e.g. category_name[0], store_group[7]
                if (preg_match('/^'.preg_quote($group, '/').'\[\d+\]$/u', $key)) {
                    $n = $norm($val);
                    if ($n === null || $n === '') {
                        continue;
                    }
                    if (isset($seen[$n])) {
                        // found duplicate anywhere in the group
                        return false;
                    }
                    $seen[$n] = true;
                }
            }

            return true;
        });

        // Validator::replacer('row_distinct', function ($message, $attribute, $rule, $parameters) {
        //   $group = $parameters[0] ?? 'このフィールド';
        //   return "{$group} は同一行内で重複できません。";
        // });

        Validator::extend('authorized_import_category', function ($attribute, $value, $parameters, $validator) {
            $type = $parameters[0] ?? 'category';

            $user = current_user();
            if (! $user) {
                return true;
            }

            $current = trim((string) $value);
            if ($current === '') {
                return true;
            }

            // ------------------------------------------------------------
            // Request-local cache (static): avoids N+1 DB queries on import
            // ------------------------------------------------------------
            static $catByName = []; // name => Category|null
            static $expenseCatExistsByName = []; // name => bool
            static $mainCatByName = []; // name => ProductMainCategory|null
            static $userAllowedMainCatIds = '__not_loaded__'; // int[]|null|'__not_loaded__'

            if ($userAllowedMainCatIds === '__not_loaded__') {
                // Use shared helper (ADMIN => null/unrestricted, otherwise allowed ids).
                try {
                    $userAllowedMainCatIds = expense_allowed_product_main_category_ids();
                } catch (\Throwable $e) {
                    $userAllowedMainCatIds = [];
                }
            }

            // ADMIN or unrestricted user scope
            if ($userAllowedMainCatIds === null) {
                if ($type === 'expense_category') {
                    if (! array_key_exists($current, $expenseCatExistsByName)) {
                        $expenseCatExistsByName[$current] = ExpenseCategory::where('expenses_category_name', $current)->exists();
                    }

                    return $expenseCatExistsByName[$current];
                }

                return true;
            }

            if ($type === 'category') {
                if (! array_key_exists($current, $catByName)) {
                    $catByName[$current] = Category::where('category_name', $current)->first();
                }
                $category = $catByName[$current];

                if ($category && $category->product_main_category_id) {
                    $pid = (int) $category->product_main_category_id;
                    if ($pid > 0 && ! in_array($pid, $userAllowedMainCatIds, true)) {
                        return false;
                    }
                }
                // also allow expense-category names in "category_name[]" slots
                if (! $category) {
                    if (! array_key_exists($current, $expenseCatExistsByName)) {
                        $expenseCatExistsByName[$current] = ExpenseCategory::where('expenses_category_name', $current)->exists();
                    }

                    return $expenseCatExistsByName[$current];
                }
            } elseif ($type === 'main_category') {
                if (! array_key_exists($current, $mainCatByName)) {
                    $mainCatByName[$current] = ProductMainCategory::where('name', $current)->first();
                }
                $mainCategory = $mainCatByName[$current];

                if ($mainCategory) {
                    $mid = (int) $mainCategory->id;
                    if ($mid > 0 && ! in_array($mid, $userAllowedMainCatIds, true)) {
                        return false;
                    }
                }
            } elseif ($type === 'expense_category') {
                // existence check only (authorization handled elsewhere)
                if (! array_key_exists($current, $expenseCatExistsByName)) {
                    $expenseCatExistsByName[$current] = ExpenseCategory::where('expenses_category_name', $current)->exists();
                }

                return $expenseCatExistsByName[$current];
            }

            return true;
        });

        Validator::replacer('authorized_import_category', function ($message, $attribute, $rule, $parameters) {
            return '登録しようとしているカテゴリーが紐づくメインカテゴリーは、ログイン中のアカウントに権限がありません。';
        });

        Auth::resolved(function ($auth) {
            $auth->viaRequest('tenants', function ($request) {
                new Product;
                new ExpensesOrder;
                if ($userId = $request->session()->get('tenant_user_id')) {
                    return User::find($userId);
                }

                return null;
            });
        });

        Auth::resolved(function ($auth) {
            $auth->viaRequest('tenants_front', function ($request) {
                if ($userId = $request->session()->get('front_tenant_user_id')) {
                    return FrontUser::find($userId);
                }

                return null;
            });
        });

        //
        if ($this->app->runningInConsole()) {
            $this->commands([LinkTenantStorageCommand::class]);
            // if (config('database.default') === 'pgsql') {
            //   //$schema = DB::selectOne('SHOW search_path')->search_path;
            //   //Log::info('Queue worker starting with schema: ' . $schema);
            // }
        }

        // すべてのモデルに対してタイムスタンプを設定
        Model::creating(function ($model) {
            $model->created_at = Carbon::now(config('app.timezone', 'Asia/Tokyo'));
        });

        Model::updating(function ($model) {
            $model->updated_at = Carbon::now(config('app.timezone', 'Asia/Tokyo'));
        });

        $this->configureBlade();

        // Register File I/O Benchmark Storage macro
        $this->registerFileIOBenchmarkMacro();

        //
    }

    /**
     * Register Storage macro for file I/O benchmarking.
     *
     * Usage example:
     *   Storage::benchmark(fn($disk) => $disk->get('path/to/file'), 'storage_get', 'path/to/file', ['disk' => 'backend']);
     */
    private function registerFileIOBenchmarkMacro(): void
    {
        Storage::macro('benchmark', function (
            callable $callback,
            string $operation,
            string $path,
            array $context = []
        ) {
            return FileIOBenchmark::wrapStorageOperation(
                $callback,
                $operation,
                $path,
                $context
            );
        });
    }

    /**
     * Configure timezone, locale, and date behavior.
     *
     * Sets default timezone, uses immutable Carbon, and applies Japanese locale.
     */
    private function configureDates(): void
    {
        date_default_timezone_set(config('app.timezone', 'Asia/Tokyo'));
        Date::use(CarbonImmutable::class);
        Carbon::setLocale('ja');
    }

    /**
     * Configure application command behavior.
     *
     * Disables destructive DB commands in production and configures request exceptions.
     */
    private function configureCommands(): void
    {
        DB::prohibitDestructiveCommands(App::isProduction());
        RequestException::dontTruncate();
        // In Case to Query SQL
        // DB::listen(function ($query) {
        //   if (App::isLocal()) {
        //     logger()->info($query->sql, $query->bindings);
        //   }
        // });
    }

    /**
     * Configure model behavior globally.
     *
     * Enables strict mode, disables mass assignment protection,
     * and enables automatic eager loading to avoid N+1 queries.
     */
    private function configureModels(): void
    {
        // User::observe(UserObserver::class);
        Model::shouldBeStrict();
        Model::unguard();
        // N+1 Query問題解決
        // 参考: https://laravel-news.com/laravel-12-8-0
        Model::automaticallyEagerLoadRelationships();
    }

    /**
     * Configure Vite options during local development.
     *
     * Enables Vite and aggressive prefetching for optimized local builds.
     */
    private function configureVite(): void
    {
        if (App::isLocal()) {
            config(['vite.enabled' => true]);
        }
        Vite::useAggressivePrefetching();
    }

    /**
     * Flush model cache globally on key Eloquent events.
     * - saved: covers created + updated
     * - deleted/restored/forceDeleted: other write paths
     */
    private function registerGlobalModelCacheFlush(): void
    {
        $patterns = [
            'eloquent.created:*',
            'eloquent.updated:*',
            'eloquent.saved:*',
            'eloquent.deleted:*',
            'eloquent.restored:*',
            'eloquent.forceDeleted:*',
        ];

        foreach ($patterns as $pattern) {
            Event::listen($pattern, function (string $event, array $payload) {
                $model = $payload[0] ?? null;

                if ($model && method_exists($model, 'flushCache')) {
                    // Avoid failing the write if cache flush throws
                    rescue(fn () => $model->flushCache(), report: false);
                }
            });
        }
    }

    /**
     * Configure custom Blade directives and components.
     *
     * Registers layout components, permission and role checks, asset resolvers,
     * and tenant-aware directives for view rendering.
     *
     * @return void
     */
    private function configureBlade()
    {
        View::composer('*', function ($view) {
            $themeVarsPath = resource_path('views/tenant/Back/layouts/theme_vars.php');
            $vars = file_exists($themeVarsPath) ? include $themeVarsPath : [];
            $view->with($vars);
        });
        // admin レイアウトの登録
        Blade::component('admin.layouts.app', 'app-layout');

        // admin コンポーネントの名前空間設定
        Blade::componentNamespace('App\\View\\Components\\Admin', 'admin');

        // admin ビューの名前空間追加
        View::addNamespace('admin', resource_path('views/admin'));

        // admin コンポーネントのパスを指定
        Blade::componentNamespace('', 'admin');
        // tenant レイアウトの登録
        Blade::component('layouts.master', 'tenant-layout');

        // tenant コンポーネントの名前空間設定
        Blade::componentNamespace('App\\View\\Components\\Tenant', 'tenant');

        // tenant ビューの名前空間追加
        View::addNamespace('tenant', resource_path('views/tenant'));

        // tenant コンポーネントのパスを指定
        Blade::componentNamespace('', 'tenant');

        Blade::component('tenant.components.sidebar', 'tenant-sidebar');
        Blade::component('tenant.components.footer', 'tenant-footer');
        Blade::component('tenant.components.header', 'tenant-header');

        // 1. Namespace for backend component classes (if you use them)
        Blade::componentNamespace('App\\View\\Components\\Backend', 'backend');

        // 2. View namespace (so you can use view('backend::file') for layouts)
        View::addNamespace('backend', resource_path('views/tenant/Back'));

        // 3. Register specific Blade views as alias components
        Blade::component('tenant.Back.layouts.sidebars', 'back-sidebar');
        // Blade::component('tenant.Back.layouts.footer', 'back-footer');
        Blade::component('tenant.Back.layouts.headers', 'back-header');
        Blade::component('tenant.Back.layouts.paginate', 'back-paginate');
        Blade::component('tenant.Back.layouts.guest', 'back-guest-layout');
        // Register 'back::' namespace for anonymous components in tenant/Back/components
        Blade::anonymousComponentNamespace('tenant.Back.components', 'back');

        // Permission check directives
        // 権限チェックディレクティブ
        Blade::if('permission', function ($permissions) {
            // {{-- Single permission check / 単一の権限チェック --}}
            // @permission('edit-user')
            //     <a href="{{ route('users.edit', $user) }}" class="btn btn-primary">
            //         Edit User / ユーザー編集
            //     </a>
            // @endpermission
            return has_permission($permissions);
        });

        Blade::if('has_any_permission', function ($permissions) {
            // {{-- Multiple permission check (any) / 複数の権限チェック（いずれか） --}}
            // @anyPermission(['create-user', 'edit-user'])
            //     <div class="user-controls">
            //         <!-- User controls / ユーザーコントロール -->
            //     </div>
            // @endanyPermission
            return has_any_permission($permissions);
        });

        Blade::if('allPermissions', function ($permissions) {
            // {{-- Multiple permission check (all) / 複数の権限チェック（全て） --}}
            // @allPermissions(['create-user', 'edit-user', 'delete-user'])
            //     <div class="admin-controls">
            //         <!-- Admin controls / 管理者コントロール -->
            //     </div>
            // @endallPermissions
            return has_all_permissions($permissions);
        });

        Blade::if('role', function ($roles) {
            // {{-- Role check / ロールチェック --}}
            // @role('admin')
            //     <div class="admin-panel">
            //         <!-- Admin panel / 管理者パネル -->
            //     </div>
            // @endrole
            return has_role($roles);
        });

        Blade::if('has_role', function ($roles) {
            // {{-- Role check / ロールチェック --}}
            // @role('admin')
            //     <div class="admin-panel">
            //         <!-- Admin panel / 管理者パネル -->
            //     </div>
            // @endrole
            return has_role($roles);
        });

        Blade::if('has_any_roles', function ($roles) {
            // {{-- Role check / ロールチェック --}}
            // @role('admin')
            //     <div class="admin-panel">
            //         <!-- Admin panel / 管理者パネル -->
            //     </div>
            // @endrole
            return has_any_roles($roles);
        });

        Blade::if('has_all_roles', function ($roles) {
            // {{-- Role check / ロールチェック --}}
            // @role('admin')
            //     <div class="admin-panel">
            //         <!-- Admin panel / 管理者パネル -->
            //     </div>
            // @endrole
            return has_all_roles($roles);
        });
        /**
         * テナント固有の翻訳を取得
         *
         * @param  string  $key
         * @param  array  $replace
         * @param  string|null  $locale
         * @return string
         */
        Blade::if('tenant_trans', function ($key, $replace = [], $locale = null) {
            //       {{-- 基本的な翻訳 --}}
            // <h1>@tenant_trans('welcome.title')</h1>

            // {{-- パラメータを含む翻訳 --}}
            // <p>@tenant_trans('welcome.greeting', ['name' => $user->name])</p>

            // {{-- 特定の言語で翻訳 --}}
            // <span>@tenant_trans('welcome.message', [], 'ja')</span>
            return tenant_trans($key, $replace, $locale);
        });
        /**
         * Log with detailed trace including file, line, and function.
         *
         * @param  string  $message  The log message
         * @param  array  $data  Additional data to log
         * @param  string  $channel  The log channel (e.g., 'tenant', 'stack', etc.)
         * @param  array  $context  Additional log context
         */
        Blade::if('log_message', function ($message, $data = [], $channel = 'tenant', array $context = []) {
            //       {{-- 基本的なログメッセージ --}}
            // @log_message('ページが読み込まれました')

            // {{-- データを含むログメッセージ --}}
            // @log_message('ユーザーアクション', ['user_id' => $user->id, 'action' => 'login'])

            // {{-- カスタムチャンネルでのログ --}}
            // @log_message('デバッグ情報', [], 'debug')
            return log_message($message, $data, $channel, $context);
        });

        /**
         * Generate a tenant-specific asset path.
         *
         * @param  string  $path
         * @return string
         */
        Blade::directive('tenant_asset', function ($expression) {
            //       {{-- テナント固有のアセットパスをディレクティブとして使用 --}}
            // <link rel="stylesheet" href="@tenant_asset('css/style.css')">

            // {{-- 結果例: <link rel="stylesheet" href="https://example.com/tenants/tenant1/css/style.css"> --}}
            return "<?php echo tenant_asset($expression); ?>";
        });

        /**
         * Get the current tenant.
         *
         * @return Tenant|null
         */
        Blade::if('current_tenant', function () {
            //       @current_tenant
            //     <div class="tenant-info">
            //         <h1>{{ current_tenant()->name }}</h1>
            //         <p>ドメイン: {{ current_tenant()->domain }}</p>
            //     </div>
            // @else
            //     <div class="no-tenant">
            //         <p>テナントが設定されていません</p>
            //     </div>
            // @endcurrent_tenant
            return current_tenant();
        });

        /**
         * Get the path to a tenant-specific directory within storage/app/public.
         *
         * @param  string  $tenantDomain
         * @param  string  $path
         * @return string
         */
        Blade::if('front_tenant_path', function ($tenantDomain, $path = '') {
            //       {{-- テナント固有のパスを変数として使用 --}}
            // <p>テナントのパス: {{ front_tenant_path('tenant1', 'uploads') }}</p>

            // {{-- 結果例: /var/www/storage/app/public/tenants/tenant1/uploads --}}

            // {{-- テナント固有のパスが存在する場合に表示 --}}
            // @front_tenant_path('tenant1', 'images')
            //     <div class="tenant-images">
            //         <p>テナント画像ディレクトリが存在します</p>
            //         {{-- ここに画像表示ロジックなど --}}
            //     </div>
            // @else
            //     <p>テナント画像ディレクトリが見つかりません</p>
            // @endfront_tenant_path
            return front_tenant_path($tenantDomain, $path);
        });

        /**
         * Get the path to a tenant-specific directory.
         *
         * @param  string  $tenantDomain
         * @param  string  $path
         * @return string
         */
        Blade::if('tenant_path', function ($tenantDomain, $path = '') {
            //       {{-- テナント固有のパスを変数として使用 --}}
            // <p>テナントのパス: {{ tenant_path('tenant1', 'uploads') }}</p>

            // {{-- 結果例: /var/www/storage/tenants/tenant1/uploads --}}

            // {{-- テナント固有のパスが存在する場合に表示 --}}
            // @tenant_path('tenant1', 'images')
            //     <div class="tenant-images">
            //         <p>テナント画像ディレクトリが存在します</p>
            //         {{-- ここに画像表示ロジックなど --}}
            //     </div>
            // @else
            //     <p>テナント画像ディレクトリが見つかりません</p>
            // @endtenant_path
            return tenant_path($tenantDomain, $path);
        });

        // Register the TenantContext facade alias:
        AliasLoader::getInstance()->alias('TenantContext', \App\Http\Facades\TenantContext::class);
    }

    private function healthCheck(): void
    {
        $isProd = app()->environment(['production', 'staging']); // treat staging like prod if you want

        // Common checks (run everywhere)
        $checks = [
            DatabaseCheck::new(),
            DebugModeCheck::new(), // ensures APP_DEBUG is off in prod
            EnvironmentCheck::new(), // shows current env/service name
            UsedDiskSpaceCheck::new()
                ->warnWhenUsedSpaceIsAbovePercentage((int) env('HEALTH_WARN_DISK_PCT', $isProd ? 80 : 90))
                ->failWhenUsedSpaceIsAbovePercentage((int) env('HEALTH_FAIL_DISK_PCT', $isProd ? 90 : 98)),
            CpuLoadCheck::new()
                ->failWhenLoadIsHigherInTheLast5Minutes((float) env('HEALTH_CPU_5M_FAIL', $isProd ? 2.5 : 6.0))
                ->failWhenLoadIsHigherInTheLast15Minutes((float) env('HEALTH_CPU_15M_FAIL', $isProd ? 2.0 : 5.0)),
            DatabaseConnectionCountCheck::new()
                ->warnWhenMoreConnectionsThan((int) env('HEALTH_DB_CONN_WARN', $isProd ? 50 : 150))
                ->failWhenMoreConnectionsThan((int) env('HEALTH_DB_CONN_FAIL', $isProd ? 100 : 300)),
        ];

        $redisEnabledByUsage = in_array(env('CACHE_STORE'), ['redis'], true)
            || in_array(env('QUEUE_CONNECTION'), ['redis'], true)
            || in_array(env('SESSION_DRIVER'), ['redis'], true);
        $redisEnabled = filter_var(
            env('HEALTH_REDIS_ENABLED', $redisEnabledByUsage ? 'true' : 'false'),
            FILTER_VALIDATE_BOOLEAN
        );

        if ($redisEnabled) {
            $checks[] = RedisLatencyCheck::connection(env('HEALTH_REDIS_CONN', 'default'))
                ->warnWhenSlowerThan((float) env('HEALTH_REDIS_WARN_MS', 5))
                ->failWhenSlowerThan((float) env('HEALTH_REDIS_FAIL_MS', 50))
                ->label('Redis latency');

            $checks[] = RedisCheck::new();

            $redisMemoryCheck = filter_var(
                env('HEALTH_REDIS_MEMORY_CHECK', $isProd ? 'true' : 'false'),
                FILTER_VALIDATE_BOOLEAN
            );
            if ($redisMemoryCheck) {
                $checks[] = RedisMemoryUsageCheck::new()
                    ->failWhenAboveMb((int) env('HEALTH_REDIS_MEMORY_FAIL_MB', 1000));
            }
        }

        if ($isProd) {
            // Production-only (heavier / stricter)
            $checks[] = SecurityAdvisoriesCheck::new(); // runs composer audit under the hood
            // $checks[] = ScheduleCheck::new(); // verifies scheduler heartbeat
            // Add RedisCheck/HorizonCheck/S3 checks here if relevant to prod

            $checks[] = QueryLatencyCheck::new()
                ->usingQuery('SELECT 1') // or 'SELECT count(*) FROM users'
                ->warnWhenSlowerThan((float) env('HEALTH_DB_WARN_MS', $isProd ? 200 : 500))
                ->failWhenSlowerThan((float) env('HEALTH_DB_FAIL_MS', $isProd ? 1000 : 2000))
                ->label('DB latency');

            $checks[] = HttpLatencyCheck::url(env('HEALTH_HTTP_URL', config('app.url').'/up'))
                ->warnWhenSlowerThan((float) env('HEALTH_HTTP_WARN_MS', $isProd ? 300 : 800))
                ->failWhenSlowerThan((float) env('HEALTH_HTTP_FAIL_MS', $isProd ? 2000 : 4000))
                ->timeout((float) env('HEALTH_HTTP_TIMEOUT', 5))
                ->label('HTTP latency');
        } else {
            // Dev-only (faster, optional)
            // - Keep SecurityAdvisoriesCheck for CI jobs instead of local dev if slow.
            // - You can skip ScheduleCheck locally if scheduler isn’t running.
            // - You can add a “Local Mail” or “Local Services” ping if helpful.
        }

        Health::checks($checks);
    }
}
