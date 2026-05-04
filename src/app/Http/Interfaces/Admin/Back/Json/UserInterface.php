<?php

namespace App\Http\Interfaces\Admin\Back\Json;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

interface UserInterface
{
    /**
     * Get all users with optional search filtering.
     *
     * @return JsonResponse
     */
    public function get_all(Request $request, $data);

    /**
     * Get a single user by ID.
     *
     * @param  int  $user_id
     * @return JsonResponse
     */
    public function get_one(Request $request, $data);

    /**
     * Store a new user into the database.
     *
     * @return JsonResponse
     */
    public function store(Request $request, $data);

    /**
     * Update a user record by ID.
     *
     * @return JsonResponse
     */
    public function update(Request $request, int $id, $data);

    /**
     * Delete one or more users by ID(s).
     *
     * @return JsonResponse
     */
    public function destroy(Request $request, $data);
}
