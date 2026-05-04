<?php

namespace App\Http\Services\Tenant\Back\Json;

use App\Http\Inputs\GuardInput;
use App\Http\Repositories\Tenant\Back\Json\GuardsRepository;
use App\Models\Tenant\Back\User;
use App\Support\PerformanceProfiler;
use Exception;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\Permission\Models\Role;

class GuardsService
{
    protected $repository;

    public function __construct(GuardsRepository $repository)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $this->repository = $repository;
    }

    // Auto Role and Permissions Given to These Guards When One Role or Permissions are Created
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

        return $this->repository->index($inputs);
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

        return $this->repository->store($inputs);
    }

    /**
     * Retrieve a specific role by ID.
     *
     * This method finds a role by its ID and loads its associated permissions.
     * It supports retrieving roles across different guards.
     *
     * @param  GuardInput  $inputss  Validated request
     * @param  string  $tenant_name  Tenant identifier
     * @param  string  $role_id  ID of the role to retrieve
     * @return Role Role with its permissions
     *
     * @throws Exception If role retrieval fails
     */
    public function show(GuardInput $inputs, string $tenant_name, string $role_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->show($inputs, $tenant_name, $role_id);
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

        return $this->repository->update($inputs, $tenant_name, $role_id);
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

        return $this->repository->destroy($inputs, $tenant_name, $role_id);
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

        return $this->repository->permission_store($inputs);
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

        return $this->repository->permission_update($inputs, $permission_id);
    }

    /**
     * Delete a permission across all guards
     *
     * @param  GuardInput  $inputss
     */
    public function permission_destroy(GuardInput $inputs, string $tenant_name, string $permission_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->permission_destroy($inputs, $tenant_name, $permission_id);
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

        return $this->repository->getAllPermissions($inputs);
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

        return $this->repository->syncPermissions($inputs, $tenant_name, $role_id);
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

        return $this->repository->getRolesByGuard($inputs);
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

        return $this->repository->assignRole($inputs, $tenant_name, $user_id);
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

        return $this->repository->assignPermissions($inputs, $tenant_name, $user_id);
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

        return $this->repository->updatePermissions($inputs, $tenant_name, $user_id);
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

        return $this->repository->bulkUpdatePermissions($userPermissionUpdates);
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

        return $this->repository->updateRoles($inputs, $tenant_name, $user_id);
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

        return $this->repository->bulkUpdateRoles($userRoleUpdates);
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

        return $this->repository->getUserRolesAndPermissions($inputs, $tenant_name, $user_id);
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

        return $this->repository->removeRoles($inputs, $tenant_name, $user_id);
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

        return $this->repository->removePermissions($inputs, $tenant_name, $user_id);
    }
}
