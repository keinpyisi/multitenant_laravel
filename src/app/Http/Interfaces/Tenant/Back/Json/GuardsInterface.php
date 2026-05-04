<?php

namespace App\Http\Interfaces\Tenant\Back\Json;

use App\Http\Requests\Tenant\Back\Json\GuardsRequest;
use Illuminate\Http\JsonResponse;

interface GuardsInterface
{
    /**
     * Display a listing of guard resources.
     *
     * @param  GuardsRequest  $requests  The request instance.
     * @param  mixed  $data  The data to be returned.
     * @return JsonResponse
     */
    public function index(GuardsRequest $requests, $data);

    /**
     * Store a newly created guard resource.
     *
     * @param  GuardsRequest  $requests  The request instance with data to store.
     * @param  mixed  $data  The resulting data or exception.
     * @return JsonResponse
     */
    public function store(GuardsRequest $requests, $data);

    /**
     * Display a specific guard resource by ID.
     *
     * @param  GuardsRequest  $requests  The request instance.
     * @param  string  $id  The resource identifier.
     * @param  mixed  $data  The result or exception.
     * @return JsonResponse
     */
    public function show(GuardsRequest $requests, string $id, $data);

    /**
     * Update a specific guard resource by ID.
     *
     * @param  GuardsRequest  $requests  The request instance.
     * @param  string  $id  The resource identifier.
     * @param  mixed  $data  The updated data or exception.
     * @return JsonResponse
     */
    public function update(GuardsRequest $requests, string $id, $data);

    /**
     * Remove a specific guard resource by ID.
     *
     * @param  GuardsRequest  $requests  The request instance.
     * @param  string  $id  The resource identifier.
     * @param  mixed  $data  The deletion result or exception.
     * @return JsonResponse
     */
    public function destroy(GuardsRequest $requests, string $id, $data);

    /**
     * Store new permissions for a guard.
     *
     * @param  GuardsRequest  $request  The request containing permission data.
     * @param  mixed  $data  The result or exception.
     * @return JsonResponse
     */
    public function permission_store(GuardsRequest $request, $data);

    /**
     * Update an existing permission.
     *
     * @param  GuardsRequest  $request  The request containing updated permission data.
     * @param  string  $id  The permission identifier.
     * @param  mixed  $data  The result or exception.
     * @return JsonResponse
     */
    public function permission_update(GuardsRequest $request, string $id, $data);

    /**
     * Delete a specific permission by tenant and name.
     *
     * @param  GuardsRequest  $requests  The request instance.
     * @param  string  $tenant_name  The name of the tenant.
     * @param  mixed  $data  The result or exception.
     * @return JsonResponse
     */
    public function permission_destroy(GuardsRequest $requests, string $tenant_name, $data);

    /**
     * Retrieve all permissions.
     *
     * @param  GuardsRequest  $request  The request instance.
     * @param  mixed  $data  The permission list or exception.
     * @return JsonResponse
     */
    public function getAllPermissions(GuardsRequest $request, $data);

    /**
     * Sync permissions to a specific role.
     *
     * @param  GuardsRequest  $request  The request instance.
     * @param  mixed  $data  The result or exception.
     * @return JsonResponse
     */
    public function syncPermissions(GuardsRequest $request, $data);

    /**
     * Retrieve roles by guard name.
     *
     * @param  GuardsRequest  $request  The request instance.
     * @param  mixed  $data  The result or exception.
     * @return JsonResponse
     */
    public function getRolesByGuard(GuardsRequest $request, $data);

    /**
     * Assign a role to a user.
     *
     * @param  GuardsRequest  $request  The request instance.
     * @param  mixed  $data  The result or exception.
     * @return JsonResponse
     */
    public function assignRole(GuardsRequest $request, $data);

    /**
     * Assign direct permissions to a user.
     *
     * @param  GuardsRequest  $request  The request instance.
     * @param  mixed  $data  The result or exception.
     * @return JsonResponse
     */
    public function assignPermissions(GuardsRequest $request, $data);

    /**
     * Update direct permissions for a user.
     *
     * @param  GuardsRequest  $request  The request instance.
     * @param  mixed  $data  The result or exception.
     * @return JsonResponse
     */
    public function updatePermissions(GuardsRequest $request, $data);

    /**
     * Update roles for a user.
     *
     * @param  GuardsRequest  $request  The request instance.
     * @param  mixed  $data  The result or exception.
     * @return JsonResponse
     */
    public function updateRoles(GuardsRequest $request, $data);

    /**
     * Get all roles and permissions for a user.
     *
     * @param  GuardsRequest  $request  The request instance.
     * @param  mixed  $data  The user’s roles and permissions or exception.
     * @return JsonResponse
     */
    public function getUserRolesAndPermissions(GuardsRequest $request, $data);

    /**
     * Remove roles from a user.
     *
     * @param  GuardsRequest  $request  The request instance.
     * @param  mixed  $data  The result or exception.
     * @return JsonResponse
     */
    public function removeRoles(GuardsRequest $request, $data);

    /**
     * Remove direct permissions from a user.
     *
     * @param  GuardsRequest  $request  The request instance.
     * @param  mixed  $data  The result or exception.
     * @return JsonResponse
     */
    public function removePermissions(GuardsRequest $request, $data);
}
