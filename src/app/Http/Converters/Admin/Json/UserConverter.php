<?php

namespace App\Http\Converters\Admin\Json;

use App\Http\Interfaces\Admin\Back\Json\UserInterface;
use App\Http\Traits\UtalityTraits;
use App\Support\PerformanceProfiler;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UserConverter implements UserInterface
{
    use UtalityTraits;

    private Request $requests;

    /**
     * Constructor for the UserConverter.
     *
     * @param  Request  $requests  The request instance for user operations.
     */
    public function __construct(Request $requests)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $this->requests = $requests;
        //
    }

    /**
     * Get all users with optional search filtering.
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
     * Get a single user by ID.
     *
     * @param  int  $user_id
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
     * Store a new user into the database.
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
     * Update a user record by ID.
     *
     * @return JsonResponse
     */
    public function update(Request $request, int $id, $data)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        if ($data instanceof Exception) {
            return $this->error_send(Response::HTTP_INTERNAL_SERVER_ERROR, $data);
        }

        return $this->send_api(Response::HTTP_OK, $data);
    }

    /**
     * Delete one or more users by ID(s).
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
