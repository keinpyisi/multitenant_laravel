<?php

namespace App\Http\Repositories\Tenant\Back\Json;

use App\Enums\TenantContextKey;
use App\Http\Facades\TenantContext;
use App\Http\Inputs\GuardInput;
use App\Http\Traits\TracksActivityTrait;
use App\Models\Tenant\Back\User;
use App\Models\Tenant\Front\FrontUser;
use App\Support\PerformanceProfiler;
use Exception;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class GuardsRepository
{
    use TracksActivityTrait;

    // Auto Role and Permissions Given to These Guards When One Role or Permissions are Created
    protected $guards = ['sanctum', 'tenants'];

    /**
     * Display a listing of roles.
     *
     * This method retrieves a paginated list of roles based on the provided request parameters.
     * It supports filtering by guard name, searching by name, sorting, and pagination.
     *
     * @param  GuardInput  $inputs  The validated request containing filter parameters
     *                              - guard_name: The guard to filter roles by (defaults to 'sanctum')
     *                              - search: Optional search term to filter roles by name
     *                              - sort_by: Field to sort by (defaults to 'created_at')
     *                              - sort_order: Sort direction 'asc' or 'desc' (defaults to 'desc')
     *                              - per_page: Number of items per page (defaults to 10)
     * @return LengthAwarePaginator A paginated collection of roles
     *
     * @throws Exception If an error occurs during the query execution
     */
    public function index(GuardInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            $query = Role::query()
                ->where('guard_name', $inputs->guard_name ?? 'sanctum')
                ->with('permissions');

            // Search functionality
            if (! empty($inputs->keyword)) {
                $searchTerm = $inputs->keyword;
                $query->where('name', 'like', "%{$searchTerm}%");
            }

            if (! empty($inputs->permission_name)) {
                $permissionNames = is_array($inputs->permission_name) ? $inputs->permission_name : [$inputs->permission_name];
                // Skip if 'all' is selected (can be part of a multi-select)
                $filtered = array_filter($permissionNames, fn ($name) => $name !== 'all');
                if (! empty($filtered)) {
                    log_message('Filtering by permission names:', $filtered);
                    $query->whereHas('permissions', function ($subQuery) use ($filtered) {
                        foreach ($filtered as $name) {
                            $subQuery->orWhere('name', 'like', "%{$name}%");
                        }
                    });
                }
            }

            // Sorting
            $sortField = $inputs->sort_by ?? 'id';
            $sortOrder = $inputs->sort_order ?? 'asc';
            $query->orderBy($sortField, $sortOrder);

            // Pagination
            $perPage = $inputs->per_page ?? (TenantContext::get(TenantContextKey::SETTINGS->value)['per_page'] ?? 10);
            if ($perPage === 'all' || $perPage === 0) {
                $roles = $query->get();
            } else {
                $roles = $query->paginate((int) $perPage);
            }

            return $roles;
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     * Store a newly created role across all guards.
     *
     * This method creates a role with the given name and optional permissions
     * for all configured guards. It ensures consistency across different
     * authentication guards.
     *
     * @param  GuardInput  $inputs  Validated request containing role details
     * @return array Created roles with their permissions
     *
     * @throws Exception If role creation fails
     */
    public function store(GuardInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();
            // Create roles for both guards
            $roles = $this->createRoleForAllGuards($inputs->name, $inputs->permission_ids ?? []);
            DB::commit();
            $this->addRecentActivity('ユーザーロールを作成しました');

            return $roles;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Retrieve a specific role by ID.
     *
     * This method finds a role by its ID and loads its associated permissions.
     * It supports retrieving roles across different guards.
     *
     * @param  GuardInput  $inputs  Validated request
     * @param  string  $tenant_name  Tenant identifier
     * @param  string  $role_id  ID of the role to retrieve
     * @return Role Role with its permissions
     *
     * @throws Exception If role retrieval fails
     */
    public function show(GuardInput $inputs, string $tenant_name, string $role_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            $role = Role::where('id', $role_id)->firstOrFail();

            return $role->load('permissions');
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     * Update an existing role across all guards.
     *
     * This method updates a role's name and permissions across all configured
     * guards. It ensures that the role remains consistent across different
     * authentication contexts.
     *
     * @param  GuardInput  $inputs  Validated request containing updated role details
     * @param  string  $tenant_name  Tenant identifier
     * @param  string  $role_id  ID of the role to update
     * @return array Updated roles with their new permissions
     *
     * @throws Exception If role update fails
     */
    public function update(GuardInput $inputs, string $tenant_name, string $role_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();
            $updatedRoles = $this->updateRoleForAllGuards($role_id, $inputs->name, $inputs->permission_ids ?? []);

            DB::commit();

            $data = [
                'roles' => collect($updatedRoles)->map(fn ($role) => $role->load('permissions')),
            ];
            $this->addRecentActivity('ユーザーロールを更新しました');

            return $data;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Delete a role across all guards and optionally transfer users to another role
     *
     * @param  string  $role_id  The ID of the role to delete
     * @param  string|null  $transfer_role_id  Optional role ID to transfer users to
     * @return array Result information
     */
    public function destroy(GuardInput $inputs, string $tenant_name, string $role_id, $transfer_role_id = null)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();

            // Find the original role
            $originalRole = Role::findOrFail($role_id);
            $roleName = $originalRole->name;

            // Find transfer role if provided
            $transferRoleName = null;
            if ($transfer_role_id) {
                $transferRole = Role::findOrFail($transfer_role_id);
                $transferRoleName = $transferRole->name;
            }

            $deletedRoles = [];
            $transferredUsers = [];

            // Process roles across all guards
            foreach ($this->guards as $guard) {
                $guardRole = Role::where('name', $roleName)->where('guard_name', $guard)->first();

                if ($guardRole) {
                    // Find transfer role for this guard
                    $guardTransferRole = null;
                    if ($transferRoleName) {
                        $guardTransferRole = Role::where('name', $transferRoleName)->where('guard_name', $guard)->first();
                    }

                    // Find users with this role
                    $userModel = $this->getUserModelForGuard($guard);
                    if ($userModel) {
                        $users = $userModel::whereHas('roles', function ($query) use ($guardRole) {
                            $query->where('id', $guardRole->id);
                        })
                            ->get();

                        // Transfer users to new role or just remove the old one
                        foreach ($users as $user) {
                            $user->removeRole($guardRole);

                            if ($guardTransferRole) {
                                $user->assignRole($guardTransferRole);
                                $transferredUsers[] = [
                                    'id' => $user->id,
                                    'guard' => $guard,
                                    'from_role' => $guardRole->name,
                                    'to_role' => $guardTransferRole->name,
                                ];
                            }
                        }
                    }

                    if ($guardRole) {
                        // Store role ID before deletion
                        $deletedRoles[] = [
                            'id' => $guardRole->id,
                            'name' => $guardRole->name,
                            'guard_name' => $guardRole->guard_name,
                        ];

                        // Remove all permissions from role
                        if (method_exists($guardRole, 'syncPermissions')) {
                            $guardRole->syncPermissions([]);
                        }

                        // Delete role
                        DB::table('roles')->where('id', $guardRole->id)->delete();
                    }
                }
            }

            DB::commit();
            $this->addRecentActivity('ユーザーロールを削除しました');

            return [
                'data' => [
                    'deleted_roles' => $deletedRoles,
                    'transferred_users' => $transferredUsers,
                ],
            ];
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Create a new permission across all configured guards.
     *
     * This method creates a permission with the given name for each configured
     * authentication guard. It ensures that the permission exists consistently
     * across different guards.
     *
     * @param  GuardInput  $inputs  Validated request containing permission details
     * @return array Created permissions for each guard
     *
     * @throws Exception If permission creation fails
     */
    public function permission_store(GuardInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            $data = [];
            DB::beginTransaction();

            foreach ($this->guards as $guard) {
                // Check if permission already exists for this guard
                $existingPermission = Permission::where('name', $inputs->name)->where('guard_name', $guard)->first();

                // Create permission only if it doesn't already exist
                if (! $existingPermission) {
                    $newPermission = Permission::create([
                        'name' => $inputs->name,
                        'guard_name' => $guard,
                    ]);

                    $data[] = $newPermission;
                } else {
                    // If permission exists, add it to the data array
                    $data[] = $existingPermission;
                }
            }

            DB::commit();
            $this->addRecentActivity('ユーザー権限を作成しました');

            return $data;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Update an existing permission across all guards.
     *
     * This method updates a permission's name across all configured guards,
     * ensuring consistency and handling various edge cases.
     *
     * @param  GuardInput  $inputs  Validated request with new permission details
     * @param  string  $permission_id  ID of the permission to update
     * @return array|Exception Updated permissions or exception
     */
    public function permission_update(GuardInput $inputs, string $permission_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();

            // Find the original permission
            $originalPermission = Permission::findOrFail($permission_id);
            $oldName = $originalPermission->name;

            $updatedPermissions = [];

            // Update permissions across all guards
            foreach ($this->guards as $guard) {
                // Find permission with the same name for this guard
                $guardPermission = Permission::where('name', $oldName)->where('guard_name', $guard)->first();

                if ($guardPermission) {
                    // Update existing permission
                    $guardPermission->update([
                        'name' => $inputs->name,
                    ]);

                    $updatedPermissions[] = $guardPermission->fresh();
                } else {
                    // Create permission for this guard if it doesn't exist
                    $newPermission = Permission::create([
                        'name' => $inputs->name,
                        'guard_name' => $guard,
                    ]);

                    $updatedPermissions[] = $newPermission;
                }
            }

            // Update any roles that had the old permission
            $this->updateRolesWithNewPermissionName($oldName, $inputs->name);

            DB::commit();
            $this->addRecentActivity('ユーザー権限を更新しました');

            return $updatedPermissions;
        } catch (Exception $e) {
            DB::rollBack();

            return $e;
        }
    }

    /**
     * Remove a specific permission from roles.
     *
     * This method finds and removes a given permission from roles
     * that have been assigned that permission.
     *
     * @param  Permission  $permission  The permission to remove
     * @return array Information about removed permissions from roles
     */
    private function removePermissionFromRoles($permission)
    {
        // Track removed permissions and affected roles
        $removalResult = [
            'total_affected_roles' => 0,
            'affected_roles' => [],
        ];

        // Get all roles that have this permission
        $roles = Role::whereHas('permissions', function ($query) use ($permission) {
            $query->where('id', $permission->id);
        })->get();

        // Remove permission from each role
        foreach ($roles as $role) {
            $role->revokePermissionTo($permission);
            $removalResult['affected_roles'][] = [
                'role_id' => $role->id,
                'role_name' => $role->name,
                'guard' => $role->guard_name,
            ];
            $removalResult['total_affected_roles']++;
        }
        $this->addRecentActivity('ユーザー権限を破棄しました');

        return $removalResult;
    }

    /**
     * Delete a permission across all guards
     */
    public function permission_destroy(GuardInput $inputs, string $tenant_name, string $permission_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();

            // Find the original permission
            $originalPermission = Permission::find($permission_id);
            if (! $originalPermission) {
                throw new Exception(__('messages.permission_not_found', ['id' => $permission_id]));
            }

            $permissionName = $originalPermission->name;
            $deletedPermissions = [];

            // Delete permission across all guards
            foreach ($this->guards as $guard) {
                // Find permission with the same name for this guard
                $guardPermission = Permission::where('name', $permissionName)->where('guard_name', $guard)->first();

                if ($guardPermission) {
                    // Store permission info before deletion
                    $deletedPermissions[] = [
                        'id' => $guardPermission->id,
                        'name' => $guardPermission->name,
                        'guard_name' => $guardPermission->guard_name,
                    ];

                    // Remove permission from roles
                    $this->removePermissionFromRoles($guardPermission);

                    // Remove permission from users
                    $this->removePermissionFromUsers($guardPermission);

                    // Delete permission
                    DB::table('permissions')->where('id', $guardPermission->id)->delete();
                }
            }

            DB::commit();
            $this->addRecentActivity('ユーザー権限を削除しました');

            return [
                'data' => [
                    'deleted_permissions' => $deletedPermissions,
                ],
            ];
        } catch (Exception $e) {
            DB::rollBack();

            return $e;
        }
    }

    /**
     * Remove a specific permission from users across a guard.
     *
     * This method finds and removes a given permission from users
     * who have been directly assigned that permission.
     *
     * @param  Permission  $permission  The permission to remove
     * @return array Information about removed permissions
     */
    private function removePermissionFromUsers($permission)
    {
        // Track removed permissions and affected users
        $removalResult = [
            'total_affected_users' => 0,
            'affected_users' => [],
        ];
        // Get the appropriate user model for this guard
        $userModel = $this->getUserModelForGuard($permission->guard_name);
        if (! $userModel) {
            return $removalResult;
        }

        // Get users that have this permission directly
        $users = $userModel::whereHas('permissions', function ($query) use ($permission) {
            $query->where('id', $permission->id);
        })
            ->get();

        // Remove permission from each user
        foreach ($users as $user) {
            $user->revokePermissionTo($permission);
            // Track affected users
            $removalResult['affected_users'][] = [
                'user_id' => $user->id,
            ];
            $removalResult['total_affected_users']++;
        }

        return $removalResult;
    }

    /**
     * Update roles with a new permission name across all guards.
     *
     * This method finds roles with an old permission and updates them to use a new permission
     * while maintaining consistency across different guards.
     *
     * @param  string  $oldName  The original permission name
     * @param  string  $newName  The new permission name
     */
    private function updateRolesWithNewPermissionName($oldName, $newName)
    {
        // For each guard, find roles with the old permission and update them
        foreach ($this->guards as $guard) {
            // Find the old and new permissions
            $oldPermission = Permission::where('name', $oldName)->where('guard_name', $guard)->first();

            $newPermission = Permission::where('name', $newName)->where('guard_name', $guard)->first();

            if ($oldPermission && $newPermission) {
                // Find roles that had the old permission
                $roles = Role::where('guard_name', $guard)
                    ->whereHas('permissions', function ($query) use ($oldPermission) {
                        $query->where('id', $oldPermission->id);
                    })
                    ->get();

                // Update each role to use the new permission
                foreach ($roles as $role) {
                    $role->revokePermissionTo($oldPermission);
                    $role->givePermissionTo($newPermission);
                }
            }
        }
    }

    /**
     * Retrieve all permissions with optional filtering and pagination.
     *
     * This method fetches permissions for a specific guard with support for
     * searching, sorting, and pagination.
     *
     * @param  GuardInput  $inputs  Validated request with filter parameters
     * @return LengthAwarePaginator Paginated permissions
     *
     * @throws Exception If permission retrieval fails
     */
    public function getAllPermissions(GuardInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            $query = Permission::query()->where('guard_name', $inputs->guard_name ?? 'sanctum');

            // Sorting
            $sortField = $inputs->sort_by ?? 'id';
            $sortOrder = $inputs->sort_order ?? 'asc';
            $query->orderBy($sortField, $sortOrder);

            // Pagination
            $perPage = $inputs->per_page ?? 10;
            if ($perPage === 'all' || $perPage === 0) {
                $permissions = $query->get();
            } else {
                $permissions = $query->paginate((int) $perPage);
            }

            return $permissions;
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     * Synchronize permissions for a specific role.
     *
     * This method updates the permissions associated with a role,
     * ensuring consistency across guards.
     *
     * @param  GuardInput  $inputs  Validated request with permission IDs
     * @param  string  $tenant_name  Tenant identifier
     * @param  string  $role_id  ID of the role to update
     * @return Role Updated role with permissions
     *
     * @throws Exception If permission synchronization fails
     */
    public function syncPermissions(GuardInput $inputs, string $tenant_name, string $role_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();
            $role = Role::where('id', $role_id)->first();
            $role->syncPermissions($inputs->permission_ids);

            DB::commit();

            return $role->load('permissions');
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Retrieve roles for a specific guard with pagination and sorting.
     *
     * This method fetches roles for a given guard with support for
     * sorting and pagination.
     *
     * @param  GuardInput  $inputs  Validated request with filter parameters
     * @return LengthAwarePaginator Paginated roles
     *
     * @throws Exception If role retrieval fails
     */
    public function getRolesByGuard(GuardInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            $roles = Role::where('guard_name', $inputs->guard_name ?? 'sanctum');
            // Sorting
            $sortField = $inputs->sort_by ?? 'id';
            $sortOrder = $inputs->sort_order ?? 'asc';
            $roles->orderBy($sortField, $sortOrder);

            // Pagination
            $perPage = $inputs->per_page ?? 10;
            $roles = $roles->paginate($perPage);

            return $roles;
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     * Assign roles to a user across multiple guards.
     *
     * This method assigns roles to a user, ensuring consistency
     * across different authentication guards.
     *
     * @param  GuardInput  $inputs  Validated request with role IDs
     * @param  string  $tenant_name  Tenant identifier
     * @param  string  $user_id  ID of the user to assign roles to
     * @return User User with assigned roles and permissions
     *
     * @throws Exception If role assignment fails
     */
    public function assignRole(GuardInput $inputs, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();

            $user = User::findOrFail($user_id);
            if (! empty($inputs->role_ids)) {
                $this->assignRolesAcrossGuards($user, $inputs->role_ids, ['sanctum', 'tenants']);
            }

            DB::commit();
            $user = $user->load('roles', 'permissions');
            $this->addRecentActivity('ユーザーにロールを与えました');

            return $user;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Assign direct permissions to a user across multiple guards.
     *
     * This method assigns permissions to a user, ensuring consistency
     * across different authentication guards.
     *
     * @param  GuardInput  $inputs  Validated request with permission IDs
     * @param  string  $tenant_name  Tenant identifier
     * @param  string  $user_id  ID of the user to assign permissions to
     * @return User User with assigned permissions
     *
     * @throws Exception If permission assignment fails
     */
    public function assignPermissions(GuardInput $inputs, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();

            $user = User::findOrFail($user_id);

            if (! empty($inputs->permission_ids)) {
                $this->assignPermissionsAcrossGuards($user, $inputs->permission_ids, ['sanctum', 'tenants']);
            }

            DB::commit();
            $this->addRecentActivity('ユーザーに権限を与えました');

            return $user->load('roles', 'permissions');
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Assign permissions across multiple guards.
     *
     * This method ensures that permissions are created and assigned
     * consistently across specified guards.
     *
     * @param  User  $user  User to assign permissions to
     * @param  array  $permissionIds  IDs of permissions to assign
     * @param  array  $guards  Guards to ensure permissions exist in
     * @return array IDs of assigned permissions
     */
    private function assignPermissionsAcrossGuards($user, $permissionIds, $guards = ['sanctum', 'tenants'])
    {
        // Get original permissions
        $originalPermissions = Permission::whereIn('id', $permissionIds)->get();

        // Collect all permission IDs to sync
        $allPermissionIds = [];

        // Include original permissions
        $allPermissionIds = array_merge($allPermissionIds, $originalPermissions->pluck('id')->toArray());

        // For each guard, ensure permissions exist and collect their IDs
        foreach ($guards as $guard) {
            foreach ($originalPermissions as $originalPerm) {
                $guardPerm = Permission::firstOrCreate([
                    'name' => $originalPerm->name,
                    'guard_name' => $guard,
                ]);
                $allPermissionIds[] = $guardPerm->id;
            }
        }

        // Sync all permissions at once
        $user->permissions()->sync($allPermissionIds);

        return $allPermissionIds;
    }

    /**
     * Update direct permissions for a user across multiple guards.
     *
     * This method replaces all existing permissions with the given permission IDs,
     * ensuring consistency across different authentication guards.
     *
     * @param  GuardInput  $inputs  Validated request with permission IDs
     * @param  string  $tenant_name  Tenant identifier
     * @param  string  $user_id  ID of the user to update permissions for
     * @return User User with updated permissions
     *
     * @throws Exception If permission update fails
     */
    public function updatePermissions(GuardInput $inputs, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();
            $user = User::findOrFail($user_id);

            if (! empty($inputs->permission_ids)) {
                $this->updatePermissionsAcrossGuards($user, $inputs->permission_ids);
            } else {
                $user->permissions()->detach();
            }

            DB::commit();
            $this->addRecentActivity('ユーザーから権限を更新しました');

            return $user->load('roles', 'permissions');
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Bulk update permissions for multiple users.
     *
     * @param  array  $userPermissionUpdates  Array of user permission update details
     * @return array Bulk update results
     *               $bulkUpdates = [
     *               [
     *               'user_id' => 1,
     *               'permission_ids' => [1, 2]
     *],
     *[
     *    'user_id' => 2,
     *    'permission_ids' => [3, 4]
     *]
     *];
     *$result = $this->bulkUpdatePermissions($bulkUpdates);
     */
    public function bulkUpdatePermissions(array $userPermissionUpdates)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();

            // Track bulk update results
            $bulkUpdateResults = [];

            foreach ($userPermissionUpdates as $updateData) {
                try {
                    $guardInputs = new GuardInput;
                    $guardInputs = GuardInput::fromArray([
                        'permission_ids' => $updateData['permission_ids'] ?? [],
                    ]);
                    // Validate required fields
                    if (empty($updateData['user_id'])) {
                        throw new InvalidArgumentException('Missing user_id.');
                    }
                    $tenantName = $updateData['tenant_name'] ?? '';

                    // Perform permission update for the user
                    $result = $this->updatePermissions($guardInputs, $tenantName, $updateData['user_id']);

                    $bulkUpdateResults[$updateData['user_id']] = $result;
                } catch (Exception $individualUpdateException) {
                    $bulkUpdateResults[$updateData['user_id']] = [
                        'success' => false,
                        'message' => 'Failed to update user permissions',
                        'error' => $individualUpdateException->getMessage(),
                    ];
                }
            }

            // Commit the transaction
            DB::commit();

            return $bulkUpdateResults;
        } catch (Exception $e) {
            // Rollback the transaction
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Update permissions across multiple guards.
     *
     * This method ensures that permissions are updated consistently
     * across specified guards, replacing all existing permissions.
     *
     * @param  User  $user  User to update permissions for
     * @param  array  $permissionIds  IDs of permissions to assign
     * @param  array  $guards  Guards to ensure permissions exist in
     * @return array IDs of assigned permissions
     */
    private function updatePermissionsAcrossGuards($user, $permissionIds, $guards = ['sanctum', 'tenants'])
    {
        // Validate input
        if (empty($permissionIds)) {
            // If no permissions provided, detach all existing permissions
            $user->permissions()->detach();

            return [];
        }

        $originalPermissions = Permission::whereIn('id', $permissionIds)->get();

        $allPermissionIds = [];

        // For each guard, ensure permissions exist and collect their IDs
        foreach ($guards as $guard) {
            $guardPermissionIds = [];

            foreach ($originalPermissions as $originalPerm) {
                // Find or create permission for this guard
                $guardPerm = Permission::firstOrCreate([
                    'name' => $originalPerm->name,
                    'guard_name' => $guard,
                ]);

                $guardPermissionIds[] = $guardPerm->id;
            }

            // Merge guard-specific permission IDs
            $allPermissionIds = array_merge($allPermissionIds, $guardPermissionIds);
        }

        // Remove existing permissions and sync new ones
        $user->permissions()->detach();
        $user->permissions()->attach($allPermissionIds);

        return $allPermissionIds;
    }

    /**
     * Assign roles across multiple guards without detaching existing roles
     *
     * @param  $user  The user to assign roles to
     * @param  array  $roleIds  IDs of roles to assign
     * @param  array  $guards  Guards to ensure roles exist for
     * @return array Array of all role IDs assigned
     */
    private function assignRolesAcrossGuards($user, $roleIds, $guards = ['sanctum', 'tenants'])
    {
        // Get original roles
        $originalRoles = Role::with('permissions')->whereIn('id', $roleIds)->get();
        if ($originalRoles->isEmpty()) {
            return [];
        }

        // Get existing user roles to preserve them
        $existingRoleIds = $user->roles()->pluck('id')->toArray();

        // Collect all role IDs to sync
        $allRoleIds = $existingRoleIds;

        // Add original roles
        $allRoleIds = array_merge($allRoleIds, $originalRoles->pluck('id')->toArray());

        // For each guard, ensure roles exist and collect their IDs
        foreach ($guards as $guard) {
            foreach ($originalRoles as $originalRole) {
                // Create or find role for this guard
                $guardRole = Role::firstOrCreate([
                    'name' => $originalRole->name,
                    'guard_name' => $guard,
                ]);

                // Get original role permissions
                $originalPermissions = $originalRole->permissions;
                $guardPermissionIds = [];

                // Create or find permissions for this guard
                foreach ($originalPermissions as $originalPerm) {
                    $guardPerm = Permission::firstOrCreate([
                        'name' => $originalPerm->name,
                        'guard_name' => $guard,
                    ]);
                    $guardPermissionIds[] = $guardPerm->id;
                }

                // Sync permissions to the role
                if (! empty($guardPermissionIds)) {
                    $guardRole->syncPermissions($guardPermissionIds);
                }

                // Add role ID to collection if not already included
                if (! in_array($guardRole->id, $allRoleIds)) {
                    $allRoleIds[] = $guardRole->id;
                }
            }
        }
        // Sync all roles at once (keeping existing roles)
        $user->roles()->syncWithoutDetaching($allRoleIds);

        // Also assign all permissions from these roles directly to the user
        $this->assignPermissionsFromRoles($user, $allRoleIds);
        $this->addRecentActivity('ユーザーにロールを与えましまた');

        return $allRoleIds;
    }

    /**
     * Assign all permissions from roles directly to user
     *
     * @param  $user  The user to assign permissions to
     * @param  array  $roleIds  IDs of roles to get permissions from
     * @return array Array of permission IDs assigned
     */
    private function assignPermissionsFromRoles($user, $roleIds)
    {
        // Get all permissions from the roles
        $roles = Role::whereIn('id', $roleIds)->with('permissions')->get();

        $existingPermissionIds = $user->permissions()->pluck('id')->toArray();

        $allPermissionIds = $existingPermissionIds;

        // Add permissions from roles
        foreach ($roles as $role) {
            foreach ($role->permissions as $permission) {
                if (! in_array($permission->id, $allPermissionIds)) {
                    $allPermissionIds[] = $permission->id;
                }
            }
        }
        // Sync permissions without detaching existing ones
        $user->permissions()->syncWithoutDetaching($allPermissionIds);

        return $allPermissionIds;
    }

    /**
     * Update roles for a user across multiple guards.
     *
     * This method replaces all existing roles with the given role IDs,
     * ensuring consistency across different authentication guards.
     *
     * @param  GuardInput  $inputs  Validated request with role IDs
     * @param  string  $tenant_name  Tenant identifier
     * @param  string  $user_id  ID of the user to update roles for
     * @return User User with updated roles and permissions
     *
     * @throws Exception If role update fails
     */
    public function updateRoles(GuardInput $inputs, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();
            $user = User::findOrFail($user_id);
            // If role IDs are provided, update roles
            if (! empty($inputs->role_ids)) {
                // Update roles across guards
                $this->updateRolesAcrossGuards($user, $inputs->role_ids);
            } else {
                // If no roles provided, remove all existing roles
                $user->roles()->detach();
            }
            DB::commit();
            $this->addRecentActivity('ユーザーにロールを更新しましまた');

            return $user->load('roles', 'permissions');
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Update roles across multiple guards.
     *
     * This method ensures that roles are updated consistently
     * across specified guards, replacing all existing roles.
     *
     * @param  User  $user  User to update roles for
     * @param  array  $roleIds  IDs of roles to assign
     * @param  array  $guards  Guards to ensure roles exist in
     * @return array IDs of assigned roles
     */
    private function updateRolesAcrossGuards($user, $roleIds, $guards = ['sanctum', 'tenants'])
    {
        if (empty($roleIds)) {
            // If no roles provided, detach all existing roles
            $user->roles()->detach();
            $user->permissions()->detach(); // Also remove related permissions

            return [];
        }

        $originalRoles = Role::whereIn('id', $roleIds)->get();
        $allRoleIds = [];
        $allPermissionIds = [];

        // For each guard, ensure roles exist and collect their IDs
        foreach ($guards as $guard) {
            $guardRoleIds = [];
            $guardPermissionIds = [];

            foreach ($originalRoles as $originalRole) {
                // Find or create role for this guard
                $guardRole = Role::firstOrCreate([
                    'name' => $originalRole->name,
                    'guard_name' => $guard,
                ]);

                // Get and create permissions for this role
                $originalPermissions = $originalRole->permissions;
                foreach ($originalPermissions as $originalPerm) {
                    $guardPerm = Permission::firstOrCreate([
                        'name' => $originalPerm->name,
                        'guard_name' => $guard,
                    ]);

                    $guardPermissionIds[] = $guardPerm->id;
                }

                $guardRoleIds[] = $guardRole->id;
            }

            // Merge role and permission IDs
            $allRoleIds = array_merge($allRoleIds, $guardRoleIds);
            $allPermissionIds = array_merge($allPermissionIds, $guardPermissionIds);
        }

        // Remove existing roles and permissions
        $user->roles()->detach();
        $user->permissions()->detach();

        // Attach new roles and permissions
        $user->roles()->attach($allRoleIds);
        $user->permissions()->attach($allPermissionIds);

        return $allRoleIds;
    }

    /**
     * Bulk update roles for multiple users.
     *
     * @param  array  $userRoleUpdates  Array of user role update details
     * @return array Bulk update results
     *               $bulkUpdates = [
     *[
     *    'user_id' => 1,
     *    'role_ids' => [1, 2]
     *],
     *[
     *   'user_id' => 2,
     *   'role_ids' => [3, 4]
     *]
     *];
     *$result = $this->bulkUpdateRoles($bulkUpdates);
     */
    public function bulkUpdateRoles(array $userRoleUpdates)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();
            $bulkUpdateResults = [];

            foreach ($userRoleUpdates as $updateData) {
                try {
                    if (empty($updateData['user_id'])) {
                        throw new InvalidArgumentException('Missing user_id for update.');
                    }

                    $guardInputs = GuardInput::fromArray([
                        'role_ids' => $updateData['role_ids'] ?? [],
                    ]);

                    $tenantName = $updateData['tenant_name'] ?? '';

                    $result = $this->updateRoles($guardInputs, $tenantName, $updateData['user_id']);

                    $bulkUpdateResults[$updateData['user_id']] = $result;
                } catch (Exception $individualUpdateException) {
                    $bulkUpdateResults[$updateData['user_id']] = [
                        'success' => false,
                        'message' => 'Failed to update user roles',
                        'error' => $individualUpdateException->getMessage(),
                    ];
                }
            }

            DB::commit();

            return $bulkUpdateResults;
        } catch (Exception $e) {
            // Rollback the transaction
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Clean up user roles and permissions for a specific guard.
     *
     * This method removes all roles and direct permissions for a user
     * associated with a specific guard.
     *
     * @param  \App\Models\User  $user  User model
     * @param  string  $guard  Guard name to clean up
     * @return bool|Exception Indicates success or returns an exception
     */
    private function cleanupUserRolesAndPermissions($user, $guard)
    {
        try {
            // 指定されたガードのロールと権限を削除
            $user->roles()->where('guard_name', $guard)->detach();
            $user->permissions()->where('guard_name', $guard)->detach();

            return true;
        } catch (Exception $e) {
            return $e;
        }
    }

    /**
     * Retrieve a user's roles and permissions.
     *
     * This method fetches comprehensive information about a user's
     * roles and permissions across all guards.
     *
     * @param  GuardInput  $inputs  Validated request
     * @param  string  $tenant_name  Tenant identifier
     * @param  string  $user_id  User ID to retrieve
     * @return array User roles and permissions
     *
     * @throws Exception If user retrieval fails
     */
    public function getUserRolesAndPermissions(GuardInput $inputs, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            $user = User::with(['roles', 'permissions'])->findOrFail($user_id);

            return [
                'data' => [
                    'user' => $user,
                    'roles' => $user->roles,
                    'direct_permissions' => $user->getDirectPermissions(),
                    'all_permissions' => $user->getAllPermissions(),
                ],
            ];
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     * Remove specific roles from a user across guards.
     *
     * This method removes specified roles from a user, ensuring
     * consistency across different guards.
     *
     * @param  GuardInput  $inputs  Validated request with role IDs
     * @param  string  $tenant_name  Tenant identifier
     * @param  string  $user_id  User ID to remove roles from
     * @return User Updated user model
     *
     * @throws Exception If role removal fails
     */
    public function removeRoles(GuardInput $inputs, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();

            $user = User::findOrFail($user_id);

            if (! empty($inputs->role_ids)) {
                $roles = Role::whereIn('id', $inputs->role_ids)->get();

                // Remove roles from both guards
                foreach ($roles as $role) {
                    $user->removeRole($role);

                    // Remove corresponding role from other guard
                    //   $otherGuard = $role->guard_name === 'sanctum' ? 'tenant' : 'sanctum';
                    //   $otherGuardRole = Role::where('name', $role->name)->where('guard_name', $otherGuard)->first();

                    //   if ($otherGuardRole) {
                    //     $user->removeRole($otherGuardRole);
                    //   }
                }
            }

            DB::commit();
            $this->addRecentActivity('ユーザーにロールを破棄しましまた');

            return $user->load('roles', 'permissions');
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Remove specific permissions from a user across guards.
     *
     * This method removes specified permissions from a user, ensuring
     * consistency across different guards.
     *
     * @param  GuardInput  $inputs  Validated request with permission IDs
     * @param  string  $tenant_name  Tenant identifier
     * @param  string  $user_id  User ID to remove permissions from
     * @return User Updated user model
     *
     * @throws Exception If permission removal fails
     */
    public function removePermissions(GuardInput $inputs, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            DB::beginTransaction();

            $user = User::findOrFail($user_id);

            if (! empty($inputs->permission_ids)) {
                $permissions = Permission::whereIn('id', $inputs->permission_ids)->get();

                // Remove permissions from both guards
                foreach ($permissions as $permission) {
                    $user->revokePermissionTo($permission);

                    // Remove corresponding permission from other guard
                    //   $otherGuard = $permission->guard_name === 'sanctum' ? 'tenant' : 'sanctum';
                    //   $otherGuardPermission = Permission::where('name', $permission->name)
                    //     ->where('guard_name', $otherGuard)
                    //     ->first();

                    //   if ($otherGuardPermission) {
                    //     $user->revokePermissionTo($otherGuardPermission);
                    //   }
                }
            }

            DB::commit();

            return $user->load('roles', 'permissions');
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Create roles with corresponding permissions across all guards.
     *
     * This method creates or finds roles across all configured guards and assigns permissions to them.
     * If permissions don't exist for a particular guard, they will be created.
     *
     * @param  string  $name  The name of the role to create
     * @param  array  $permissions  Array of permission IDs to assign to the role
     * @return array Array of created/found roles across all guards
     *
     * The process:
     * 1. Get all original permissions based on provided IDs
     * 2. Extract unique permission names
     * 3. For each guard:
     *    - Create or find role
     *    - Find existing permissions for that guard
     *    - Create any missing permissions
     *    - Sync permissions to role
     *
     * Example usage:
     * $roles = createRoleForAllGuards('editor', [1, 2, 3]);
     *
     * @throws Exception If role creation or permission assignment fails
     */
    private function createRoleForAllGuards($name, $permissions = [])
    {
        $roles = [];

        // First, get all original permissions at once to reduce database queries
        $originalPerms = empty($permissions) ? collect() : Permission::whereIn('id', $permissions)->get();
        $permissionNames = $originalPerms->pluck('name')->unique()->toArray();

        foreach ($this->guards as $guard) {
            // Create or find role for this guard
            $role = Role::firstOrCreate([
                'name' => $name,
                'guard_name' => $guard,
            ]);

            if (! empty($permissionNames)) {
                // Find existing permissions for this guard
                $existingPermissions = Permission::whereIn('name', $permissionNames)
                    ->where('guard_name', $guard)
                    ->get()
                    ->keyBy('name');

                $permissionIds = [];

                // Create any missing permissions and collect IDs
                foreach ($permissionNames as $permName) {
                    if (isset($existingPermissions[$permName])) {
                        $permissionIds[] = $existingPermissions[$permName]->id;
                    } else {
                        $newPerm = Permission::create([
                            'name' => $permName,
                            'guard_name' => $guard,
                        ]);
                        $permissionIds[] = $newPerm->id;
                    }
                }

                // Sync permissions to role
                $role->syncPermissions($permissionIds);
            }
            $roles[] = $role;
        }

        return $roles;
    }

    /**
     * Update roles across all guards while preserving existing permissions
     *
     * @param  string  $role_id  The ID of the role to update
     * @param  string  $newName  The new name for the role
     * @param  array  $permissions  Permission IDs to sync (optional)
     * @return array Updated roles
     */
    private function updateRoleForAllGuards($role_id, $newName, $permissions = [])
    {
        $updatedRoles = [];

        // Find the original role
        $originalRole = Role::findOrFail($role_id);
        $oldName = $originalRole->name;

        // If permissions are provided, get their names
        $permissionNames = [];
        if (! empty($permissions)) {
            $originalPerms = Permission::whereIn('id', $permissions)->get();
            $permissionNames = $originalPerms->pluck('name')->unique()->toArray();
        }

        foreach ($this->guards as $guard) {
            // Find role with the same name for this guard
            $guardRole = Role::where('name', $oldName)->where('guard_name', $guard)->first();

            if ($guardRole) {
                // Get existing permissions before updating
                $existingPermissionIds = [];
                if (empty($permissions)) {
                    // If no new permissions provided, keep existing ones
                    $existingPermissionIds = $guardRole->permissions->pluck('id')->toArray();
                }
                if ($newName && $oldName !== $newName) {
                    // Only update if different
                    if (! Role::where('name', $newName)->where('guard_name', $guard)->exists()) {
                        $guardRole->update(['name' => $newName]);
                    }
                }

                if (! empty($permissionNames)) {
                    // Find existing permissions for this guard
                    $existingPermissions = Permission::whereIn('name', $permissionNames)
                        ->where('guard_name', $guard)
                        ->get()
                        ->keyBy('name');

                    $permissionIds = [];

                    // Create any missing permissions and collect IDs
                    foreach ($permissionNames as $permName) {
                        if (isset($existingPermissions[$permName])) {
                            $permissionIds[] = $existingPermissions[$permName]->id;
                        } else {
                            $newPerm = Permission::create([
                                'name' => $permName,
                                'guard_name' => $guard,
                            ]);
                            $permissionIds[] = $newPerm->id;
                        }
                    }

                    // Sync new permissions to role
                    $guardRole->syncPermissions($permissionIds);
                } else {
                    // If no new permissions provided, keep existing ones
                    $guardRole->syncPermissions($existingPermissionIds);
                }

                $updatedRoles[] = $guardRole->fresh();
            } else {
                // Create role for this guard if it doesn't exist
                $newRole = Role::create([
                    'name' => $newName,
                    'guard_name' => $guard,
                ]);

                if (! empty($permissionNames)) {
                    // Handle permissions same as above
                    $existingPermissions = Permission::whereIn('name', $permissionNames)
                        ->where('guard_name', $guard)
                        ->get()
                        ->keyBy('name');

                    $permissionIds = [];

                    foreach ($permissionNames as $permName) {
                        if (isset($existingPermissions[$permName])) {
                            $permissionIds[] = $existingPermissions[$permName]->id;
                        } else {
                            $newPerm = Permission::create([
                                'name' => $permName,
                                'guard_name' => $guard,
                            ]);
                            $permissionIds[] = $newPerm->id;
                        }
                    }

                    $newRole->syncPermissions($permissionIds);
                }

                $updatedRoles[] = $newRole;
            }
        }

        // Update users that had the old role
        if ($oldName !== $newName) {
            $this->updateUsersWithNewRoleName($oldName, $newName);
        }
        // After all roles are updated, re-sync permissions to users that have this role

        // STEP 0: Preload all users and map their S_ permissions by user ID
        $allSPermissionsByUserId = [];

        foreach ($updatedRoles as $role) {
            $usersWithRole = $role
                ->users()
                ->with(['roles.permissions', 'permissions'])
                ->get();


            // Now process the users
            foreach ($usersWithRole as $user) {
                $userGuard = $role->guard_name;

                //  Reuse preloaded S_ permissions
                $previousSPermissionNames = $allSPermissionsByUserId[$user->id] ?? [];

                // STEP 2: Sync only role permissions (overwrites)
                $rolePermissionNames = $user->roles
                    ->flatMap(fn ($r) => $r->permissions)
                    ->filter(fn ($perm) => $perm->guard_name === $userGuard)
                    ->pluck('name')
                    ->unique()
                    ->toArray();

                $rolePermissions = Permission::whereIn('name', $rolePermissionNames)->where('guard_name', $userGuard)->get();

                $user->syncPermissions($rolePermissions);
                app(PermissionRegistrar::class)->forgetCachedPermissions();

                // STEP 3: Re-attach preserved S_ permissions
                foreach ($previousSPermissionNames as $permName) {
                    $permission = Permission::firstOrCreate(
                        ['name' => $permName, 'guard_name' => $userGuard],
                        ['created_at' => now(), 'updated_at' => now()],
                    );

                    $user->givePermissionTo($permission->name);
                }
            }
        }

        return $updatedRoles;
    }

    /**
     * Update users with a new role name across all guards.
     *
     * This method finds users with an old role and updates them to use a new role
     * while maintaining consistency across different guards.
     *
     * @param  string  $oldName  The original role name
     * @param  string  $newName  The new role name
     */
    private function updateUsersWithNewRoleName($oldName, $newName)
    {
        // For each guard, find users with the old role and update them
        foreach ($this->guards as $guard) {
            // Find the old and new roles
            $oldRole = Role::where('name', $oldName)->where('guard_name', $guard)->first();

            $newRole = Role::where('name', $newName)->where('guard_name', $guard)->first();

            if ($oldRole && $newRole) {
                // Find users that had the old role
                $userModel = $this->getUserModelForGuard($guard);
                if (! $userModel) {
                    continue;
                }

                $users = $userModel::whereHas('roles', function ($query) use ($oldRole) {
                    $query->where('id', $oldRole->id);
                })
                    ->get();

                // Update each user to use the new role
                foreach ($users as $user) {
                    // Only update if the role names are different
                    if ($oldName !== $newName) {
                        $user->removeRole($oldRole);
                        $user->assignRole($newRole);
                    }
                }
            }
        }
    }

    /**
     * Get the user model class for a specific guard.
     *
     * This method returns the appropriate user model based on the guard name.
     *
     * @param  string  $guard  The guard name
     * @return string|null The fully qualified user model class name
     */
    private function getUserModelForGuard($guard)
    {
        $models = [
            'sanctum' => User::class,
            'tenants' => User::class,
            'tenants_front' => FrontUser::class,
            'sanctum_front' => FrontUser::class,
            // Add other guards and their models here
        ];

        return $models[$guard] ?? null;
    }

    /**
     * Get or create permissions for a specific guard.
     *
     * This method ensures that permissions exist for a given guard by:
     * 1. Retrieving existing permissions
     * 2. Creating missing permissions based on original permission names
     *
     * @param  array  $permissionIds  Array of permission IDs to process
     * @param  string  $guard  Guard name to ensure permissions exist for
     * @return Collection Collection of permissions
     *
     * @throws Exception If permission creation fails
     */
    private function getOrCreatePermissionsForGuard($permissionIds, $guard)
    {
        $permissions = Permission::whereIn('id', $permissionIds)->where('guard_name', $guard)->get();

        // If permissions don't exist for this guard, create them
        if ($permissions->count() < count($permissionIds)) {
            $existingPermissionNames = $permissions->pluck('name')->toArray();
            $originalPermissions = Permission::whereIn('id', $permissionIds)->get();

            foreach ($originalPermissions as $originalPermission) {
                if (! in_array($originalPermission->name, $existingPermissionNames)) {
                    $newPermission = Permission::create([
                        'name' => $originalPermission->name,
                        'guard_name' => $guard,
                    ]);
                    $permissions->push($newPermission);
                }
            }
        }

        return $permissions;
    }
}
