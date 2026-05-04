<?php

namespace App\Http\Controllers\Tenant\Back\Json;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Inputs\GuardInput;
use App\Http\Interfaces\Tenant\Back\Json\GuardsInterface;
use App\Http\Requests\Tenant\Back\Json\GuardsRequest;
use App\Http\Services\Tenant\Back\Json\GuardsService;
use App\Http\Traits\UtalityTraits;
use App\Support\PerformanceProfiler;
use Exception;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Class GuardsJson
 *
 * Handles full role/permission lifecycle management across multi-guard systems:
 * - tenants (backend PHP sessions)
 * - sanctum (backend API tokens)
 * - tenants_front (frontend PHP sessions)
 * - sanctum_front (frontend API tokens)
 *
 * 全体仕様:
 * テナントおよびサンクタムガードにおける、ロール・パーミッションの作成・更新・同期・削除を一括管理。
 */
/**
 * Overall Specification / 全体仕様
 *
 * Role/Permission Creation / ロールと権限の作成:
 * - Creates in both tenant and sanctum guards
 * - テナントとSanctum両方のガードで作成
 * - Tenant guard is for PHP backend sessions / テナントガードはPHPバックエンドセッション用
 * - Sanctum guard is for Backend API sessions / Sanctumガードは API バックエンドセッション用
 *
 * Role/Permission Deletion / ロールと権限の削除:
 * - Deletes from both tenant and sanctum guards
 * - テナントとSanctum両方のガードから削除
 *
 * Role/Permission Assignment / ロールと権限の割り当て:
 * - Assigns to user in both tenant and sanctum guards
 * - テナントとSanctum両方のガードでユーザーに割り当て
 *
 * Role/Permission Removal / ロールと権限の削除:
 * - Removes from user in both tenant and sanctum guards
 * - テナントとSanctum両方のガードでユーザーから削除
 *
 * Role/Permission Sync / ロールと権限の同期:
 * - Syncs with user in both tenant and sanctum guards
 * - テナントとSanctum両方のガードでユーザーと同期
 *
 * Role/Permission Update / ロールと権限の更新:
 * - Updates in both tenant and sanctum guards
 * - テナントとSanctum両方のガードで更新
 *
 * Role/Permission Fetching / ロールと権限の取得:
 * - Fetches from both tenant and sanctum guards
 * - テナントとSanctum両方のガードから取得
 *
 * 未投入説明
 * - tenants_front/sanctum_front
 * - sanctum_front guard is for Frontend API sessions / SanctumガードはフロントエンドAPIセッション用
 * - tenants_front guard is for Frontend PHP sessions / SanctumガードはフロントエンドPHPセッション用
 */
class GuardsJson extends Controller
{
    use UtalityTraits;

    private GuardsService $guardService;

    private GuardsInterface $guardInterface;

    /**
     * GuardsJson constructor.
     */
    public function __construct(GuardsService $guardService, GuardsInterface $guardInterface)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $this->guardService = $guardService;
        $this->guardInterface = $guardInterface;
    }

    /**
     * Get all roles across guards.
     *
     * @return JsonResponse
     */
    public function index(GuardsRequest $request)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission(Permission::defaultViewPermissions())) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->index($input);

        //
        return $this->guardInterface->index($request, $data);
    }

    /**
     * Store a new role.
     *
     * @return JsonResponse
     */
    public function store(GuardsRequest $request)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission([Permission::EDIT_PERMISSION_MASTER])) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->store($input);

        //
        return $this->guardInterface->store($request, $data);
    }

    /**
     * Show role details.
     *
     * @param  GuardsRequest  $request
     * @return JsonResponse
     */
    public function show(GuardsRequest $requests, string $tenant_name, string $role_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission(Permission::defaultViewPermissions())) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($requests);
        $data = $this->guardService->show($input, $tenant_name, $role_id);

        //
        return $this->guardInterface->show($requests, $role_id, $data);
    }

    /**
     * Update a role.
     *
     * @return JsonResponse
     */
    public function update(GuardsRequest $request, string $tenant_name, string $role_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission([Permission::EDIT_PERMISSION_MASTER])) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->update($input, $tenant_name, $role_id);

        //
        return $this->guardInterface->update($request, $tenant_name, $data);
    }

    /**
     * Delete a role and transfer to another role if needed.
     *
     * @param  GuardsRequest  $request
     * @return JsonResponse
     */
    public function destroy(GuardsRequest $requests, string $tenant_name, string $role_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission([Permission::EDIT_PERMISSION_MASTER])) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($requests);
        $data = $this->guardService->destroy($input, $tenant_name, $role_id, $requests->transfer_role_id);

        //
        return $this->guardInterface->destroy($requests, $role_id, $data);
    }

    /**
     * Store a new permission.
     *
     * @return JsonResponse
     */
    public function permission_store(GuardsRequest $request)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission([Permission::EDIT_PERMISSION_MASTER])) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->permission_store($input);

        //
        return $this->guardInterface->permission_store($request, $data);
    }

    /**
     * Update an existing permission.
     *
     * @return JsonResponse
     */
    public function permission_update(GuardsRequest $request, string $tenant_name, string $permission_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission([Permission::EDIT_PERMISSION_MASTER])) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->permission_update($input, $permission_id);

        //
        return $this->guardInterface->permission_update($request, $permission_id, $data);
    }

    /**
     * Delete a permission.
     *
     * @param  GuardsRequest  $request
     * @return JsonResponse
     */
    public function permission_destroy(GuardsRequest $requests, string $tenant_name, string $permission_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission([Permission::EDIT_PERMISSION_MASTER])) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($requests);
        $data = $this->guardService->permission_destroy($input, $tenant_name, $permission_id);

        //
        return $this->guardInterface->permission_destroy($requests, $permission_id, $data);
    }

    /**
     * Fetch all permissions across guards.
     *
     * @return JsonResponse
     */
    public function getAllPermissions(GuardsRequest $request)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission(Permission::defaultViewPermissions())) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->getAllPermissions($input);

        //
        return $this->guardInterface->getAllPermissions($request, $data);
    }

    /**
     * Sync permissions to a role.
     *
     * @return JsonResponse
     */
    public function syncPermissions(GuardsRequest $request, string $tenant_name, string $role_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission([Permission::EDIT_PERMISSION_MASTER])) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->syncPermissions($input, $tenant_name, $role_id);

        //
        return $this->guardInterface->syncPermissions($request, $data);
    }

    /**
     * Fetch roles by guard.
     *
     * @return JsonResponse
     */
    public function getRolesByGuard(GuardsRequest $request)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission(Permission::defaultViewPermissions())) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->getRolesByGuard($input);

        //
        return $this->guardInterface->getRolesByGuard($request, $data);
    }

    /**
     * Assign roles to a user.
     *
     * @return JsonResponse
     */
    public function assignRole(GuardsRequest $request, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission([Permission::EDIT_PERMISSION_MASTER])) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->assignRole($input, $tenant_name, $user_id);

        //
        return $this->guardInterface->assignRole($request, $data);
    }

    /**
     * Assign direct permissions to a user.
     *
     * @return JsonResponse
     */
    public function assignPermissions(GuardsRequest $request, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission([Permission::EDIT_PERMISSION_MASTER])) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->assignPermissions($input, $tenant_name, $user_id);

        //
        return $this->guardInterface->assignPermissions($request, $data);
    }

    /**
     * Update direct permissions for a user.
     *
     * @return JsonResponse
     */
    public function updatePermissions(GuardsRequest $request, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission([Permission::EDIT_PERMISSION_MASTER])) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->updatePermissions($input, $tenant_name, $user_id);

        //
        return $this->guardInterface->updatePermissions($request, $data);
    }

    /**
     * Update roles for a user.
     *
     * @return JsonResponse
     */
    public function updateRoles(GuardsRequest $request, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission([Permission::EDIT_PERMISSION_MASTER])) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->updateRoles($input, $tenant_name, $user_id);

        //
        return $this->guardInterface->updateRoles($request, $data);
    }

    /**
     * Get roles and permissions of a user.
     *
     * @return JsonResponse
     */
    public function getUserRolesAndPermissions(GuardsRequest $request, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission(Permission::defaultViewPermissions())) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->getUserRolesAndPermissions($input, $tenant_name, $user_id);

        //
        return $this->guardInterface->getUserRolesAndPermissions($request, $data);
    }

    /**
     * Remove roles from a user.
     *
     * @return JsonResponse
     */
    public function removeRoles(GuardsRequest $request, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission([Permission::EDIT_PERMISSION_MASTER])) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->removeRoles($input, $tenant_name, $user_id);

        //
        return $this->guardInterface->removeRoles($request, $data);
    }

    /**
     * Remove permissions from a user.
     *
     * @return JsonResponse
     */
    public function removePermissions(GuardsRequest $request, string $tenant_name, string $user_id)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if (! has_any_permission([Permission::EDIT_PERMISSION_MASTER])) {
            return $this->error_send(Response::HTTP_FORBIDDEN, new Exception('権限がありません。'));
        }
        $input = GuardInput::fromRequest($request);
        $data = $this->guardService->removePermissions($input, $tenant_name, $user_id);

        //
        return $this->guardInterface->removePermissions($request, $data);
    }
}
