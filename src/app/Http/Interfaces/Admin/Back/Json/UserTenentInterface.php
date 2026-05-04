<?php

namespace App\Http\Interfaces\Admin\Back\Json;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Class UserTenentConverter
 *
 * Handles CRUD operations for tenant-specific users in a multi-tenant Laravel environment.
 */
interface UserTenentInterface
{
    /**
     * Get all users from the tenant's schema.
     *
     * @return JsonResponse
     */
    public function get_all(Request $request, $data);

    /**
     * Retrieve a single user by ID from the tenant schema.
     *
     * @return JsonResponse
     */
    public function get_one(Request $request, $data);

    /**
     * Create a new user in the tenant schema.
     *
     * @return JsonResponse
     */
    public function store(Request $request, $data);

    /**
     * Update user data by ID in the tenant schema.
     *
     * @return JsonResponse
     */
    public function update(Request $request, $data);

    /**
     * Delete user(s) by ID(s) in the tenant schema.
     *
     * @return JsonResponse
     */
    public function destroy(Request $request, $data);
}
