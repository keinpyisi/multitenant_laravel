<?php

namespace App\Http\Converters\Admin\Json;

use App\Http\Interfaces\Admin\Back\Json\MaitainenceInterface;
use App\Http\Traits\UtalityTraits;
use App\Support\PerformanceProfiler;
use Exception;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class MaitainenceConverter implements MaitainenceInterface
{
    use UtalityTraits;

    /**
     * Request instance
     */
    private Request $request;

    /**
     * Constructor for dependency injection.
     */
    public function __construct(Request $request)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $this->request = $request;
    }

    /**
     * Retrieve all tenant records with optional search term and pagination.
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
     * Get maintenance modal HTML and existing JSON config for a given tenant.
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
     * Update or save maintenance settings as JSON for the specified tenant.
     *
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
}
