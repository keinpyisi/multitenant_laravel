<?php

namespace App\Http\Services\Admin\Back\Json;

use App\Http\Inputs\Admin\UserTenentInput;
use App\Http\Repositories\Admin\Back\Json\UserTenentRepository;
use App\Support\PerformanceProfiler;

class UserTenantService
{
    protected $repository;

    public function __construct(UserTenentRepository $repository)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $this->repository = $repository;
    }

    /**
     * Get all users from the tenant's schema.
     */
    public function get_all(UserTenentInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->get_all($inputs);
    }

    /**
     * Retrieve a single user by ID from the tenant schema.
     */
    public function get_one(UserTenentInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->get_one($inputs);
    }

    /**
     * Create a new user in the tenant schema.
     *
     * @param  Request  $request
     */
    public function store(UserTenentInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->store($inputs);
    }

    /**
     * Update user data by ID in the tenant schema.
     */
    public function update(UserTenentInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->update($inputs);
    }

    /**
     * Delete user(s) by ID(s) in the tenant schema.
     */
    public function destroy(UserTenentInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->destroy($inputs);
    }
}
