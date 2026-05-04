<?php

namespace App\Http\Interfaces\Admin\Back\Json;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\JsonResponse;

interface MaitainenceInterface
{
    /**
     * Retrieve all tenant records with optional search term and pagination.
     *
     * @return JsonResponse
     */
    public function get_all(Request $request, $data);

    /**
     * Get maintenance modal HTML and existing JSON config for a given tenant.
     *
     * @return JsonResponse
     */
    public function get_one(Request $request, $data);

    /**
     * Update or save maintenance settings as JSON for the specified tenant.
     *
     * @return JsonResponse
     */
    public function update(Request $request, string $data);
}
