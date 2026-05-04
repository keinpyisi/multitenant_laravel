<?php

namespace App\Http\Services\Admin\Back\Json;

use App\Http\Inputs\Admin\MaitainenceInput;
use App\Http\Repositories\Admin\Back\Json\MaitainenceRepository;
use App\Support\PerformanceProfiler;

class MaitainenceService
{
    protected $repository;

    public function __construct(MaitainenceRepository $repository)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $this->repository = $repository;
    }

    /**
     * Retrieve all tenant records with optional search term and pagination.
     */
    public function get_all(MaitainenceInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->get_all($inputs);
    }

    /**
     * Get maintenance modal HTML and existing JSON config for a given tenant.
     */
    public function get_one(MaitainenceInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->get_one($inputs);
    }

    /**
     * Update or save maintenance settings as JSON for the specified tenant.
     */
    public function update(MaitainenceInput $input)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->update($input);
    }
}
