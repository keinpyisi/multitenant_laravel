<?php

namespace App\Helpers;

use App\Models\Base\User;
use App\Models\Tenant\Front\FrontUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Models\Permission;

class PermissionHelper
{
    /**
     * Check if the current user has permission
     * 現在のユーザーが権限を持っているかチェック
     *
     * @param  string|array  $permissions  権限名（単数または配列）
     * @param  bool  $requireAll  全ての権限が必要かどうか
     * @return bool
     */
    public static function hasPermission($permissions, $requireAll = false)
    {
        // Get current user
        // 現在のユーザーを取得
        $user = self::getCurrentUser();

        if (! $user) {
            return false;
        }

        // Convert single permission to array
        // 単一の権限を配列に変換
        $permissions = is_array($permissions) ? $permissions : [$permissions];

        // Get current guard
        // 現在のガードを取得
        $guard = self::getCurrentGuard();

        // Check permissions based on guard
        // ガードに基づいて権限をチェック
        return self::checkGuardPermissions($user, $permissions, $guard, $requireAll);
    }

    /**
     * Check user permissions across all relevant guards
     * すべてのガードに対してユーザーの権限をチェックする
     *
     * @param  string|array  $permissions
     * @param  mixed  $user
     * @param  bool  $requireAll  true の場合、全ての権限が必要 / false の場合、いずれか1つあればOK
     */
    public static function hasPermissionUser($permissions, $user, bool $requireAll = false): bool
    {
        if (! $user) {
            return false;
        }

        // 単一権限 → 配列
        $permissions = is_array($permissions) ? $permissions : [$permissions];

        // ベースとなるチェック対象ガード一覧
        // ※ getCurrentGuard() は 'admin_web' / 'admin_api' を 'admin' に寄せている前提
        $guards = [
            'tenants',
            'sanctum',
            'web',
            'admin', // admin_web / admin_api をまとめて扱う用
            'tenants_front',
            'sanctum_front',
            config('auth.defaults.guard'),
        ];

        // すべてのガードに対して権限チェック
        foreach ($guards as $guard) {
            if (self::checkGuardPermissions($user, $permissions, $guard, $requireAll)) {
                // どれかのガードで条件を満たせば true
                return true;
            }
        }

        // どのガードでも権限が見つからなかった
        return false;
    }

    /**
     * Check if the current user has any of the given permissions
     * 現在のユーザーが指定された権限のいずれかを持っているかチェック
     *
     * @param  array  $permissions  権限名の配列
     * @return bool
     */
    public static function hasAnyPermission($permissions)
    {
        return self::hasPermission($permissions, false);
    }

    /**
     * Check if the current user has all of the given permissions
     * 現在のユーザーが指定された全ての権限を持っているかチェック
     *
     * @param  array  $permissions  権限名の配列
     * @return bool
     */
    public static function hasAllPermissions($permissions)
    {
        return self::hasPermission($permissions, true);
    }

    /**
     * Check if the current user has a role
     * 現在のユーザーが指定されたロールを持っているかチェック
     *
     * @param  string|array  $roles  ロール名（単数または配列）
     * @param  bool  $requireAll  全てのロールが必要かどうか
     * @return bool
     */
    public static function hasRole($roles, $requireAll = false)
    {
        $user = self::getCurrentUser();

        if (! $user) {
            return false;
        }

        $guard = self::getCurrentGuard();

        // Convert single role to array
        // 単一のロールを配列に変換
        $roles = is_array($roles) ? $roles : [$roles];

        foreach ($roles as $role) {
            $hasRole = $user->hasRole($role, $guard);

            if ($requireAll && ! $hasRole) {
                return false;
            }

            if (! $requireAll && $hasRole) {
                return true;
            }
        }

        return $requireAll;
    }

    /**
     * Get current authenticated user
     * 現在の認証済みユーザーを取得
     *
     * @return User|\App\Models\Tenant\Back\User|FrontUser|null
     */
    public static function getCurrentUser()
    {
        // Try tenant guard first
        // まずtenantガードを試す
        if (Auth::guard('tenants')->check()) {
            return Auth::guard('tenants')->user();
        }

        // Then try sanctum guard
        // 次にsanctumガードを試す
        if (Auth::guard('sanctum')->check()) {
            return Auth::guard('sanctum')->user();
        }

        if (Auth::guard('web')->check()) {
            return Auth::guard('web')->user();
        }

        if (Auth::guard('admin_web')->check()) {
            return Auth::guard('admin_web')->user();
        }
        if (Auth::guard('admin_api')->check()) {
            return Auth::guard('admin_api')->user();
        }

        if (Auth::guard('tenants_front')->check()) {
            return Auth::guard('tenants_front')->user();
        }

        if (Auth::guard('sanctum_front')->check()) {
            return Auth::guard('sanctum_front')->user();
        }

        // Then try default guard
        // 最後にデフォルトガードを試す
        if (Auth::check()) {
            return Auth::user();
        }

        return null;
    }

    /**
     * Get current guard name
     * 現在のガード名を取得
     *
     * @return string
     */
    public static function getCurrentGuard()
    {
        if (Auth::guard('tenants')->check()) {
            return 'tenants';
        }

        if (Auth::guard('sanctum')->check()) {
            return 'sanctum';
        }
        if (Auth::guard('web')->check()) {
            return 'web';
        }

        if (Auth::guard('admin_web')->check()) {
            return 'admin';
        }
        if (Auth::guard('admin_api')->check()) {
            return 'admin';
        }

        if (Auth::guard('tenants_front')->check()) {
            return 'tenants_front';
        }

        if (Auth::guard('sanctum_front')->check()) {
            return 'sanctum_front';
        }

        return config('auth.defaults.guard');
    }

    /**
     * Cache for user permissions within a single request
     *
     * @var array
     */
    private static $_userPermissionCache = [];

    /**
     * Check permissions for specific guard
     * 特定のガードの権限をチェック
     *
     * @param  User|\App\Models\Tenant\Back\User|FrontUser  $user  ユーザー
     * @param  array  $permissions  権限名の配列
     * @param  string  $guard  ガード名
     * @param  bool  $requireAll  全ての権限が必要かどうか
     * @return bool
     */
    private static function checkGuardPermissions($user, array $permissions, string $guard, bool $requireAll)
    {
        $userId = $user->id ?? 0;
        $cacheKey = "{$userId}_{$guard}";

        if (! isset(self::$_userPermissionCache[$cacheKey])) {
            // Get direct permissions
            $directPermissions = $user->permissions()->where('guard_name', $guard)->pluck('name')->toArray();
            // Get permissions from roles
            $rolePermissions = $user
                ->roles()
                ->where('guard_name', $guard)
                ->with('permissions')
                ->get()
                ->pluck('permissions')
                ->flatten()
                ->pluck('name')
                ->toArray();

            // Merge and normalize permissions
            $userPermissions = array_unique(array_merge($directPermissions, $rolePermissions));

            // Normalize user permissions
            self::$_userPermissionCache[$cacheKey] = array_map(fn ($p) => trim(Str::squish($p)), $userPermissions);
        }

        $normalizedUserPermissions = self::$_userPermissionCache[$cacheKey];

        foreach ($permissions as $permission) {
            // Normalize permission to check
            $normalizedPermission = trim(Str::squish(is_string($permission) ? $permission : $permission->value));

            $hasPermission = in_array($normalizedPermission, $normalizedUserPermissions, true);

            if ($requireAll && ! $hasPermission) {
                return false;
            }

            if (! $requireAll && $hasPermission) {
                return true;
            }
        }

        return $requireAll;
    }

    /**
     * Check if any of the given users (for the given model class) has the given permission(s).
     *
     * @param  class-string<Model>  $userModelClass
     * @param  int|array<int>  $userIds
     * @param  string|\App\Enums\Permission|array<string|Permission>  $permissions
     */
    public static function anyUserHasPermissionForModel(
        string $userModelClass,
        int|array $userIds,
        string|\App\Enums\Permission|array $permissions,
        bool $requireAll = false,
    ): bool {
        // --- Normalize IDs ---
        $userIds = Arr::wrap($userIds);

        if (empty($userIds)) {
            return false;
        }

        // --- Normalize to Permission enums using your enum helper ---
        $permissionEnums = \App\Enums\Permission::normalizeArray($permissions);

        if (empty($permissionEnums)) {
            return false;
        }

        // --- Convert enums → strings (what Spatie expects) ---
        $normalizedPermissions = array_map(fn (\App\Enums\Permission $p) => $p->value, $permissionEnums);

        // Load users
        $users = $userModelClass::whereIn('id', $userIds)->get();

        if ($users->isEmpty()) {
            return false;
        }

        foreach ($users as $user) {
            try {
                if ($requireAll) {
                    if (self::hasPermissionUser($permissions, $user, true)) {
                        return true;
                    }
                } else {
                    if (self::hasPermissionUser($permissions, $user, false)) {
                        return true;
                    }
                }
            } catch (PermissionDoesNotExist $e) {
                // Unknown permission name -> either log or ignore and continue
                continue;
            }
        }

        return false;
    }

    /**
     * Check if any of the given users has the given permission(s) using plain strings only.
     *
     * @param  class-string<Model>  $userModelClass
     * @param  int|array<int>  $userIds
     * @param  string|array<string>  $permissions
     */
    public static function anyUserHasPermissionForModelString(
        string $userModelClass,
        int|array $userIds,
        string|array $permissions,
        bool $requireAll = false,
    ): bool {
        // Normalize inputs
        $userIds = Arr::wrap($userIds);
        $permissions = Arr::wrap($permissions);

        if (empty($userIds) || empty($permissions)) {
            return false;
        }

        // Load users
        $users = $userModelClass::whereIn('id', $userIds)->get();

        if ($users->isEmpty()) {
            return false;
        }

        foreach ($users as $user) {
            try {
                if ($requireAll) {
                    // User must have ALL permissions
                    $hasAll = collect($permissions)->every(fn ($p) => $user->hasPermissionTo($p));
                    if ($hasAll) {
                        return true;
                    }
                } else {
                    // User must have ANY permission
                    $hasAny = collect($permissions)->contains(fn ($p) => $user->hasPermissionTo($p));
                    if ($hasAny) {
                        return true;
                    }
                }
            } catch (PermissionDoesNotExist $e) {
                // Ignore invalid permission string and continue checking
                continue;
            }
        }

        return false;
    }
}
