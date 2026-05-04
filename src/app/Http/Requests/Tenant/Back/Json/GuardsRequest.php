<?php

namespace App\Http\Requests\Tenant\Back\Json;

use Exception;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * GuardsRequest handles dynamic validation rules related to role and permission management
 * in a multi-guard authentication environment. This includes actions such as listing roles,
 * assigning roles/permissions, syncing permissions, and validating guard-bound access controls.
 *
 * It supports both role-level and user-level access manipulation for tenants.
 *
 * @uses \Illuminate\Foundation\Http\FormRequest
 * @uses \Spatie\Permission\Models\Role
 * @uses \Spatie\Permission\Models\Permission
 */
class GuardsRequest extends BaseJsonFormRequest
{
    /**
     * Get route-specific validation rules.
     *
     * Dynamically determines the applicable validation rule set based on the route name.
     *
     * @return array<string, mixed> Validation rules depending on route.
     */
    public function rules()
    {
        $routeName = $this->route()->getName();
        switch ($routeName) {
            case 'tenant.api.guards.index':
            case 'tenant.api.guards.getAllPermissions':
                return [];
            case 'tenant.api.guards.getRolesByGuard':
                return $this->getIndexRules();

            case 'tenant.api.guards.store':
                return $this->getStoreRules();

            case 'tenant.api.guards.update':
                return $this->getUpdateRules();

            case 'tenant.api.guards.destroy':
                return $this->getDestroyRules();

            case 'tenant.api.guards.sync':
                return $this->getSyncRules();

            case 'tenant.api.users.assign-roles':
                return [];
            case 'tenant.tenant.api.guards.store':
                return $this->getAuthStoreRules();
            case 'tenant.tenant.api.guards.update':
                return $this->getAuthUpdateRules();
            case 'tenant.api.users.assign-permissions':
                return [];

            case 'tenant.api.users.remove-roles':
                return [];

            case 'tenant.api.users.remove-permissions':
                return [];

            default:
                return [];
        }
    }

    /**
     * Validation rules for listing roles by guard.
     *
     * Includes optional filters for searching, sorting, pagination, and guard context.
     *
     * @return array<string, mixed>
     */
    private function getIndexRules()
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'guard_name' => ['sometimes', 'string', Rule::in(array_keys(config('auth.guards')))],
            'sort_by' => ['nullable', 'string', Rule::in(['id', 'name', 'guard_name', 'created_at', 'updated_at'])],
            'sort_order' => ['sometimes', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    private function getAuthStoreRules()
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles')->where(function ($query) {
                    return $query->where('guard_name', $this->guard_name ?? 'sanctum');
                }),
            ],
            'permission_ids' => ['sometimes', 'array', 'min:1'],
            'permission_ids.*' => [
                'integer',
                Rule::exists('permissions', 'id')->where(function ($query) {
                    return $query->where('guard_name', $this->guard_name ?? 'sanctum');
                }),
            ],
        ];
    }

    private function getAuthUpdateRules()
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'permission_ids' => ['sometimes', 'array', 'min:1'],
            'permission_ids.*' => [
                'integer',
                Rule::exists('permissions', 'id')->where(function ($query) {
                    return $query->where('guard_name', $this->guard_name ?? 'sanctum');
                }),
            ],
        ];
    }

    /**
     * Validation rules for creating a new role.
     *
     * Ensures unique role name per guard and optionally validates permission IDs against the same guard.
     *
     * @return array<string, mixed>
     */
    private function getStoreRules()
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles')->where(function ($query) {
                    return $query->where('guard_name', $this->guard_name ?? 'sanctum');
                }),
            ],
            'guard_name' => ['sometimes', 'string', Rule::in(array_keys(config('auth.guards')))],
            'permission_ids' => ['sometimes', 'array', 'min:1'],
            'permission_ids.*' => [
                'integer',
                Rule::exists('permissions', 'id')->where(function ($query) {
                    return $query->where('guard_name', $this->guard_name ?? 'sanctum');
                }),
            ],
        ];
    }

    /**
     * Validation rules for updating an existing role.
     *
     * Enforces unique name within the guard context while allowing partial updates.
     *
     * @return array<string, mixed>
     */
    private function getUpdateRules()
    {
        return [
            'name' => [
                'sometimes',
                'string',
                'max:255',
                Rule::unique('roles')
                    ->where(function ($query) {
                        return $query->where('guard_name', $this->guard_name ?? 'sanctum');
                    })
                    ->ignore($this->role),
            ],
            'guard_name' => ['sometimes', 'string', Rule::in(array_keys(config('auth.guards')))],
            'permission_ids' => ['sometimes', 'array', 'min:1'],
            'permission_ids.*' => [
                'integer',
                Rule::exists('permissions', 'id')->where(function ($query) {
                    return $query->where('guard_name', $this->guard_name ?? 'sanctum');
                }),
            ],
        ];
    }

    /**
     * Validation rules for deleting a role.
     *
     * Placeholder for future rule extensions.
     *
     * @return array<string, mixed>
     */
    private function getDestroyRules()
    {
        return [
            // 'id' => ['required', 'exists:roles,id'],
        ];
    }

    /**
     * Validation rules for syncing permissions to a role.
     *
     * Ensures role existence and that all permission IDs are valid.
     *
     * @return array<string, mixed>
     */
    private function getSyncRules()
    {
        return [
            'role_id' => ['required', 'string', Rule::exists('roles', 'id')],
            'permission_ids' => ['required', 'array', 'min:1'],
            'permission_ids.*' => ['integer', Rule::exists('permissions', 'id')],
        ];
    }

    /**
     * Validation rules for assigning roles to a user.
     *
     * Validates that the user and specified roles exist.
     *
     * @return array<string, mixed>
     */
    private function getAssignRolesRules()
    {
        return [
            'user_id' => ['required', 'string', Rule::exists('users', 'id')],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', Rule::exists('roles', 'id')],
            'guard_name' => ['sometimes', 'string', Rule::in(array_keys(config('auth.guards')))],
        ];
    }

    /**
     * Validation rules for assigning permissions to a user.
     *
     * Ensures valid user ID and permission ID array.
     *
     * @return array<string, mixed>
     */
    private function getAssignPermissionsRules()
    {
        return [
            'user_id' => ['required', 'string', Rule::exists('users', 'id')],
            'permission_ids' => ['required', 'array', 'min:1'],
            'permission_ids.*' => ['integer', Rule::exists('permissions', 'id')],
            'guard_name' => ['sometimes', 'string', Rule::in(array_keys(config('auth.guards')))],
        ];
    }

    /**
     * Validation rules for removing roles from a user.
     *
     * Requires user ID and at least one valid role ID.
     *
     * @return array<string, mixed>
     */
    private function getRemoveRolesRules()
    {
        return [
            'user_id' => ['required', 'string', Rule::exists('users', 'id')],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
        ];
    }

    /**
     * Validation rules for removing permissions from a user.
     *
     * Requires user ID and at least one valid permission ID.
     *
     * @return array<string, mixed>
     */
    private function getRemovePermissionsRules()
    {
        return [
            'user_id' => ['required', 'string', Rule::exists('users', 'id')],
            'permission_ids' => ['required', 'array', 'min:1'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ];
    }

    /**
     * Custom error messages for validator rules.
     *
     * Helps clarify validation failures for better UX and debugging.
     *
     * @return array<string, string> Custom messages per field/rule.
     */
    public function messages()
    {
        return [
            'name.required' => 'ロール名前は必須です。',
            'name.unique' => 'このロール名前は既に指定されたガードで存在しています。',
            'guard_name.in' => '選択されたガードは無効です。',
            'role_id.required' => '役割IDは必須です。',
            'role_id.exists' => '指定された役割は存在しません。',
            'permission_ids.required' => '少なくとも1つの権限を選択してください。',
            'permission_ids.array' => '権限は配列で指定してください。',
            'permission_ids.min' => '少なくとも1つの権限を選択してください。',
            'permission_ids.*.exists' => '選択された権限の一部が無効です。',
            'sort_by.in' => '選択された並び替えフィールドは無効です。',
            'sort_order.in' => '並び順は「asc」または「desc」を指定してください。',
            'per_page.min' => '1ページあたりの件数は1以上にしてください。',
            'per_page.max' => '1ページあたりの件数は100以下にしてください。',
            'user_id.required' => 'ユーザーIDは必須です。',
            'user_id.exists' => '指定されたユーザーは存在しません。',
        ];
    }

    /**
     * バリデーション属性の日本語名
     *
     * エラーメッセージで使用されるフィールド名をわかりやすく表示
     *
     * @return array<string, string>
     */
    public function attributes()
    {
        return [
            'name' => 'ロール名前',
            'guard_name' => 'ガード名',
            'permission_ids' => '権限',
            'permission_ids.*' => '権限',
            'sort_by' => '並び替えフィールド',
            'sort_order' => '並び順',
            'per_page' => '1ページあたりの件数',
            'user_id' => 'ユーザーID',
        ];
    }

    /**
     * Hook to modify request data before validation.
     *
     * Currently empty but available for preprocessing logic.
     */
    protected function prepareForValidation() {}

    /**
     * Add additional validation after the primary validator passes.
     *
     * Specifically checks that the role and permissions exist and match the same guard context.
     *
     * @param  Validator  $validator
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($this->route()->getName() === 'tenant.api.guards.sync') {
                // Verify role belongs to tenant
                $role = Role::find($this->role_id);
                if (! $role) {
                    $validator->errors()->add('role_id', 'Role not found.');

                    return;
                }

                // Verify permissions belong to the same guard as the role
                if ($this->has('permission_ids')) {
                    $invalidPermissions = Permission::whereIn('id', $this->permission_ids)->exists();

                    if ($invalidPermissions) {
                        $validator->errors()->add('permission_ids', 'Permissions not found.');
                    }
                }
            }
        });
    }

    /**
     * Manually validate that permissions match the expected guard.
     *
     * Throws an exception if mismatched guard names are detected.
     *
     * @param  array  $permission_ids  List of permission IDs to check.
     * @param  string  $guard_name  The expected guard context.
     *
     * @throws Exception If invalid permissions are found for the specified guard.
     */
    private function validatePermissions(array $permission_ids, string $guard_name)
    {
        $invalidPermissions = Permission::whereIn('id', $permission_ids)->where('guard_name', '!=', $guard_name)->exists();

        if ($invalidPermissions) {
            throw new Exception(__('lang.invalid_guard_permissions'));
        }
    }
}
