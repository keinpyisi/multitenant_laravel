<?php

namespace App\Http\Services\Admin\Back\Json;

use App\Http\Inputs\Admin\UserInput;
use App\Http\Repositories\Admin\Back\Json\UserRepositoy;
use App\Support\PerformanceProfiler;

class UserService
{
    protected $repository;

    public function __construct(UserRepositoy $repository)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $this->repository = $repository;
    }

    /**
     * Get all users with optional search filtering.
     */
    public function get_all(UserInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->get_all($inputs);
    }

    /**
     * Get a single user by ID.
     */
    public function get_one(UserInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->get_one($inputs);
    }

    /**
     * Store a new user into the database.
     */
    public function store(UserInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->store($inputs);
    }

    /**
     * Update a user record by ID.
     */
    public function update(UserInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->update($inputs);
    }

    /**
     * Delete one or more users by ID(s).
     */
    public function destroy(UserInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->destroy($inputs);
    }
}
