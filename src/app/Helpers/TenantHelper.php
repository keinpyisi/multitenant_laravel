<?php

use App\Enums\DISK;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\TenantContextKey;
use App\Helpers\PermissionHelper;
use App\Http\Facades\TenantContext;
use App\Models\Base\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

if (! function_exists('tenant_path')) {
    /**
     * Get the path to a tenant-specific directory.
     *
     * @param  string  $tenantDomain
     * @param  string  $path
     * @return string
     */
    function tenant_path($tenantDomain, $path = '')
    {
        return Storage::disk(DISK::BACKEND->value)->path($tenantDomain.($path ? '/'.$path : ''));
    }
}

if (! function_exists('front_tenant_path')) {
    /**
     * Get the path to a tenant-specific directory within storage/app/public.
     *
     * @param  string  $tenantDomain
     * @param  string  $path
     * @return string
     */
    function front_tenant_path($tenantDomain, $path = '')
    {
        return Storage::disk(DISK::FRONTEND->value)->path($tenantDomain.($path ? '/'.$path : ''));
        // return storage_path('app/public/tenants/' . $tenantDomain . ($path ? '/' . $path : ''));
    }
}

if (! function_exists('current_tenant')) {
    /**
     * Get the current tenant.
     *
     * @return Tenant|null
     */
    if (! function_exists('current_tenant')) {
        function current_tenant(): ?string
        {
            // 1) Primary: TenantContext (set by middleware, jobs, commands, etc.)
            $tenant = TenantContext::get(TenantContextKey::TENANT_NAME->value);
            if (! empty($tenant)) {
                return $tenant;
            }

            // 2) Optional: try to infer from request (only when NOT running in console)
            if (! app()->runningInConsole()) {
                $request = request();

                // Adjust this based on your routing style
                // Example: /{tenant}/back/products → first segment is tenant name
                $candidate = $request->route('tenant') ?? $request->segment(2);
                if ($request->segment(1) == 'api') {
                    $candidate = $request->route('tenant') ?? $request->segment(3);
                }

                if (! empty($candidate)) {
                    return $candidate;
                }
            }

            // 3) No tenant context available
            return null;
        }
    }
}

if (! function_exists('tenant_asset')) {
    /**
     * Generate a tenant-specific asset path.
     *
     * @param  string  $path
     * @return string
     */
    function tenant_asset($path)
    {
        $tenant = current_tenant();
        if (! $tenant) {
            throw new Exception('No tenant set for asset path.');
        }

        // Validate tenant domain doesn't contain path traversal sequences
        if (preg_match('/\.\.\/|\.\.\\\\/', $tenant->domain)) {
            throw new Exception('Invalid tenant domain');
        }

        // Ensure path doesn't start with / or contain ..
        $path = ltrim($path, '/');
        if (strpos($path, '..') !== false) {
            throw new Exception('Invalid asset path');
        }

        return asset($tenant->domain.'/'.ltrim($path, '/'));
    }
}

if (! function_exists('log_message')) {
    /**
     * Log with detailed trace including file, line, and function.
     *
     * @param  string|array  $message  The log message or array of data to log
     * @param  array|null  $data  Additional data to log
     * @param  string  $channel  The log channel (e.g., 'tenant', 'stack', etc.)
     * @param  array  $context  Additional log context
     */
    function log_message($message, array|object|string|null $data = null, string $channel = 'tenant', array $context = [])
    {
        // メッセージが配列で、データが指定されていない場合
        if (is_array($message) && $data === null) {
            // 配列全体をデータとして扱う
            $data = $message;
            $message = 'Array Data';
        }
        // メッセージが配列で、特定のフォーマットの場合
        elseif (is_array($message) && isset($message['message'])) {
            $data = $message['data'] ?? [];
            $context = $message['context'] ?? [];
            $message = $message['message'];
        }

        // Get a more extensive backtrace
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10);

        // Find the first non-vendor call
        $caller = null;
        foreach ($trace as $t) {
            if (! isset($t['file']) || strpos($t['file'], '/vendor/') === false) {
                $caller = $t;
                break;
            }
        }

        // Add trace details to the log context
        $context['file'] = $caller['file'] ?? 'N/A';
        $context['line'] = $caller['line'] ?? 'N/A';
        $context['function'] = $caller['function'] ?? 'N/A';

        // Format the log message
        $formattedMessage = formatLogMessage($message, $data, $context);

        // Log to the specified channel with the formatted message
        try {
            Log::channel($channel)->info($formattedMessage);
        } catch (Exception $e) {
            // If the specified channel doesn't exist, fall back to the default channel
            Log::info($formattedMessage);
        }
    }

    /**
     * Format the log message with proper indentation and line breaks.
     *
     * @param  string|array  $message
     * @param  array  $data
     * @param  array  $context
     * @return string
     */
    function formatLogMessage($message, $data, $context)
    {
        $formattedMessage = "[Log Message]\n";

        // Handle message formatting
        // if (is_array($message)) {
        //   $formattedMessage .= print_r($message, true) . "\n";
        // } elseif (is_object($message)) {
        //   $formattedMessage .= print_r((array) $message, true) . "\n";

        // } else {
        //   $formattedMessage .= $message . "\n";
        // }

        if (is_array($message) || is_object($message)) {
            $string = json_encode($message, JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_UNICODE, 3);
            if (strlen($string) > 100000) {
                $formattedMessage .= "[Truncated large message output]\n";
            } else {
                $formattedMessage .= $string."\n";
            }
        } else {
            $formattedMessage .= $message."\n";
        }

        // Handle data formatting
        if (! empty($data)) {
            $formattedMessage .= "[Data]\n";
            if (is_array($data) || is_object($data)) {
                try {
                    // Use a shallow depth limit to avoid circular references / memory exhaustion
                    $jsonOutput = json_encode(
                        $data,
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR,
                        4 // depth limit — prevents circular Eloquent graphs from blowing up
                    );
                    if ($jsonOutput === false || strlen($jsonOutput) > 500000) {
                        $formattedMessage .= "[Truncated: data too large or not serializable]\n";
                    } else {
                        $formattedMessage .= $jsonOutput."\n";
                    }
                } catch (Throwable $e) {
                    $formattedMessage .= '[Unserializable data: '.$e->getMessage()."]\n";
                }
            } else {
                $formattedMessage .= $data."\n";
            }
        }

        // Add trace information
        $formattedMessage .= "[Trace]\n";
        $formattedMessage .= 'File: '.$context['file']."\n";
        $formattedMessage .= 'Line: '.$context['line']."\n";
        $formattedMessage .= 'Function: '.$context['function']."\n";

        return $formattedMessage;
    }
}
if (! function_exists('json_send')) {
    /**
     * Method api_send
     * Making the Standard API JSON Format
     *
     * @param  $status  $status [200,300,404]
     * @param  $data  $data [API Data to Sent]
     * @return JsonResponse
     */
    function json_send($status, $data, $type = 'success')
    {
        $response = response()->json(
            ['status' => $status, 'type' => $type, 'data' => $data],
            $status,
            [],
            JSON_INVALID_UTF8_IGNORE,
        );

        return $response;
    }
}

if (! function_exists('tenant_trans')) {
    /**
     * テナント固有の翻訳を取得
     *
     * @param  string  $key
     * @param  array  $replace
     * @param  string|null  $locale
     * @return string
     */
    function tenant_trans($key, $replace = [], $locale = null)
    {
        $locale = $locale ?: app()->getLocale();
        $translations = app()->has('tenant.translations') ? app('tenant.translations') : [];
        $lookupKey = preg_replace('/^lang\./', '', $key);
        $value = Arr::get($translations[$locale] ?? [], $lookupKey);

        if ($value !== null) {
            foreach ($replace as $k => $v) {
                $value = str_replace(":$k", $v, $value);
            }

            return $value;
        }

        return trans($key, $replace, $locale);
    }
}

if (! function_exists('has_permission')) {
    /**
     * Check if the current user has permission
     * 現在のユーザーが権限を持っているかチェック
     *
     * @param  string|array  $permissions  権限名（単数または配列）
     * @param  bool  $requireAll  全ての権限が必要かどうか
     * @return bool
     */
    function has_permission($permissions, $requireAll = false)
    {
        return PermissionHelper::hasPermission($permissions, $requireAll);
    }
}
if (! function_exists('any_user_has_permission')) {
    /**
     * Check if any of the given users (for the given model class) has the given permission(s).
     *
     * @param  string  $userModelClass  ユーザーモデルクラス(User::class など)
     * @param  int|array  $userIds  ユーザーID or ID配列
     * @param  string|Permission|array  $permissions,  $permissions     権限名（文字列 or Enum or 配列）
     * @param  bool  $requireAll  全ての権限が必要か
     */
    function any_user_has_permission(string $userModelClass, int $userId, $permissions, bool $requireAll = false): bool
    {
        static $cache = [];

        // Normalize permissions for cache key
        $perms = is_array($permissions) ? $permissions : [$permissions];
        $permKey = implode('|', array_map(
            static fn ($p) => $p instanceof Permission ? $p->value : (string) $p,
            $perms
        ));

        $key = implode(':', [$userModelClass, $userId, $permKey, $requireAll ? '1' : '0']);

        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        if (PermissionHelper::anyUserHasPermissionForModel($userModelClass, $userId, [Permission::ADMIN], false)) {
            $cache[$key] = true;

            return true;
        }

        $result = PermissionHelper::anyUserHasPermissionForModel(
            $userModelClass,
            $userId,
            $permissions,
            $requireAll,
        );
        $cache[$key] = $result;

        return $result;
    }
}
if (! function_exists('any_user_has_permission_string')) {
    /**
     * Check if any of the given users has the given permission(s) using plain strings only.
     *
     * @param  class-string<Model>  $userModelClass
     * @param  int|array<int>  $userIds
     * @param  string|array<string>  $permissions
     */
    function any_user_has_permission_string(
        string $userModelClass,
        int $userId,
        $permissions,
        bool $requireAll = false,
    ): bool {
        static $cache = [];

        $perms = is_array($permissions) ? $permissions : [$permissions];
        $permKey = implode('|', array_map(static fn ($p) => (string) $p, $perms));

        $key = implode(':', [$userModelClass, $userId, $permKey, $requireAll ? '1' : '0', 'str']);

        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        if (
            PermissionHelper::anyUserHasPermissionForModelString(
                $userModelClass,
                $userId,
                [Permission::ADMIN->value],
                false,
            )
        ) {
            $cache[$key] = true;

            return true;
        }

        $result = PermissionHelper::anyUserHasPermissionForModelString(
            $userModelClass,
            $userId,
            $permissions,
            $requireAll,
        );
        $cache[$key] = $result;

        return $result;
    }
}

if (! function_exists('has_any_permission')) {
    /**
     * Check if the current user has any of the given permissions
     * 現在のユーザーが指定された権限のいずれかを持っているかチェック
     *
     * @param  array  $permissions  権限名の配列
     * @return bool
     */
    function has_any_permission($permissions)
    {
        if (PermissionHelper::hasAnyPermission([Permission::ADMIN->toString()])) {
            return true;
        }

        return PermissionHelper::hasAnyPermission($permissions);
    }
}

if (! function_exists('has_all_permissions')) {
    /**
     * Check if the current user has all of the given permissions
     * 現在のユーザーが指定された全ての権限を持っているかチェック
     *
     * @param  array  $permissions  権限名の配列
     * @return bool
     */
    function has_all_permissions($permissions)
    {
        // Add admin bypass for consistency
        if (PermissionHelper::hasAnyPermission([Permission::ADMIN->toString()])) {
            return true;
        }

        return PermissionHelper::hasAllPermissions($permissions);
    }
}

if (! function_exists('has_role')) {
    /**
     * Check if the current user has a role
     * 現在のユーザーが指定されたロールを持っているかチェック
     *
     * @param  string|array  $roles  ロール名（単数または配列）
     * @param  bool  $requireAll  全てのロールが必要かどうか
     * @return bool
     */
    function has_role($roles, $requireAll = false)
    {
        return PermissionHelper::hasRole($roles, $requireAll);
    }
}
if (! function_exists('has_any_roles')) {
    /**
     * Check if the current user has any of the given roles
     * 現在のユーザーが指定されたロールのいずれかを持っているかチェック
     *
     * @param  string|array  $roles  ロール名（単数または配列）
     * @param  bool  $bypassAdmin  管理者チェックをスキップするかどうか（デフォルトはfalse）
     * @return bool
     */
    function has_any_roles($roles, $bypassAdmin = false)
    {
        // 管理者チェックをスキップしない場合
        if (! $bypassAdmin) {
            if (PermissionHelper::hasRole(Role::ADMIN->toString())) {
                return true;
            }
        }

        return PermissionHelper::hasRole($roles, false);
    }
}

if (! function_exists('has_all_roles')) {
    /**
     * Check if the current user has all of the given roles
     * 現在のユーザーが指定されたロールすべてを持っているかチェック
     *
     * @param  string|array  $roles  ロール名（単数または配列）
     * @param  bool  $bypassAdmin  管理者チェックをスキップするかどうか（デフォルトはfalse）
     * @return bool
     */
    function has_all_roles($roles, $bypassAdmin = false)
    {
        // 管理者チェックをスキップしない場合
        if (! $bypassAdmin) {
            if (PermissionHelper::hasRole(Role::ADMIN->toString())) {
                return true;
            }
        }

        return PermissionHelper::hasRole($roles, true);
    }
}

if (! function_exists('current_user')) {
    /**
     * Get current authenticated user
     * 現在の認証済みユーザーを取得
     *
     * @return User|null
     */
    function current_user()
    {
        return PermissionHelper::getCurrentUser();
    }
}

if (! function_exists('expense_allowed_product_main_category_ids')) {
    /**
     * For expense data filtering: return product_main_category_id list the current user is allowed to see.
     * - ADMIN or no main categories set → null (no filter, show all).
     * - Otherwise → array of user's product main category IDs (only those expenses are visible).
     *
     * @return int[]|null
     */
    function expense_allowed_product_main_category_ids()
    {
        if (has_any_permission([Permission::ADMIN])) {
            return null;
        }

        $user = current_user();
        if (! $user || ! method_exists($user, 'productMainCategories')) {
            return null;
        }

        // Pluck from collection to avoid ambiguous "id" when both product_main_categories and pivot have id
        $ids = $user->productMainCategories()->get()->pluck('id')->filter()->map(fn ($v) => (int) $v)->unique()->values()->all();

        return empty($ids) ? null : $ids;
    }
}

if (! function_exists('current_guard')) {
    /**
     * Get current guard name
     * 現在のガード名を取得
     *
     * @return string
     */
    function current_guard()
    {
        return PermissionHelper::getCurrentGuard();
    }
}
if (! function_exists('check_role_permissions')) {
    /**
     * Check if user has role and specific permissions
     * ユーザーが特定のロールと権限を持っているかチェック
     *
     * @param  string  $role
     * @param  array  $permissions
     * @param  bool  $requireAll
     * @return bool
     */
    function check_role_permissions($role, $permissions, $requireAll = false)
    {
        // 管理者の場合は常にtrue
        if (has_role(Role::ADMIN->toString())) {
            return true;
        }

        // まずロールをチェック
        if (! has_role($role)) {
            return false;
        }

        // 権限をチェック
        return $requireAll ? has_all_permissions($permissions) : has_any_permission($permissions);
    }
}

if (! function_exists('check_roles_permissions')) {
    /**
     * Check if user has any/all roles and specific permissions
     * ユーザーが複数のロールと権限を持っているかチェック
     *
     * @param  array  $roles
     * @param  array  $permissions
     * @param  bool  $requireAllRoles
     * @param  bool  $requireAllPermissions
     * @return bool
     */
    function check_roles_permissions($roles, $permissions, $requireAllRoles = false, $requireAllPermissions = false)
    {
        // 管理者の場合は常にtrue
        if (has_role(Role::ADMIN->toString())) {
            return true;
        }

        // ロールをチェック
        $hasRoles = $requireAllRoles ? has_all_roles($roles) : has_any_roles($roles);

        if (! $hasRoles) {
            return false;
        }

        // 権限をチェック
        return $requireAllPermissions ? has_all_permissions($permissions) : has_any_permission($permissions);
    }
}
