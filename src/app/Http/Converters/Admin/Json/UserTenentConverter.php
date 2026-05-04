<?php

namespace App\Http\Converters\Admin\Json;

use App\Http\Interfaces\Admin\Back\Json\UserTenentInterface;
use App\Http\Traits\UtalityTraits;
use App\Support\PerformanceProfiler;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Class UserTenentConverter
 *
 * Handles CRUD operations for tenant-specific users in a multi-tenant Laravel environment.
 */
class UserTenentConverter implements UserTenentInterface
{
    use UtalityTraits;

    /**
     * Current request instance.
     */
    private Request $request;

    /**
     * Constructor
     */
    public function __construct(Request $request)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $this->request = $request;
    }

    /**
     * Get all users from the tenant's schema.
     *
     * @return JsonResponse
     */
    public function get_all(Request $request, $data)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if ($data instanceof Exception) {
            return $this->error_send(Response::HTTP_INTERNAL_SERVER_ERROR, $data);
        }

        return $this->send_api(Response::HTTP_OK, $data);
    }

    /**
     * Retrieve a single user by ID from the tenant schema.
     *
     * @return JsonResponse
     */
    public function get_one(Request $request, $data)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if ($data instanceof Exception) {
            return $this->error_send(Response::HTTP_INTERNAL_SERVER_ERROR, $data);
        }

        return $this->send_api(Response::HTTP_OK, $data);
    }

    /**
     * Create a new user in the tenant schema.
     *
     * @return JsonResponse
     */
    public function store(Request $request, $data)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if ($data instanceof Exception) {
            return $this->error_send(Response::HTTP_INTERNAL_SERVER_ERROR, $data);
        }

        return $this->send_api(Response::HTTP_CREATED, $data);
    }

    /**
     * Update user data by ID in the tenant schema.
     *
     * @param  int  $data
     * @return JsonResponse
     */
    public function update(Request $request, $data)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if ($data instanceof Exception) {
            return $this->error_send(Response::HTTP_INTERNAL_SERVER_ERROR, $data);
        }

        return $this->send_api(Response::HTTP_OK, $data);
    }

    /**
     * Delete user(s) by ID(s) in the tenant schema.
     *
     * @return JsonResponse
     */
    public function destroy(Request $request, $data)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if ($data instanceof Exception) {
            return $this->error_send(Response::HTTP_INTERNAL_SERVER_ERROR, $data);
        }

        return $this->send_api(Response::HTTP_OK, $data);
    }
}
