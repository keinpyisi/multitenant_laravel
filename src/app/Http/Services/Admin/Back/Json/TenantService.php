<?php

namespace App\Http\Services\Admin\Back\Json;

use App\Http\Inputs\Admin\TenantInput;
use App\Http\Inputs\Admin\UserInput;
use App\Http\Repositories\Admin\Back\Json\TenantRepository;
use App\Support\PerformanceProfiler;

class TenantService
{
    protected $repository;

    public function __construct(TenantRepository $repository)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $this->repository = $repository;
    }

    public function getAll(TenantInput $input)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->getAll($input);
    }

    public function create(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->create($inputs);
    }

    public function show(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->show($inputs);
    }

    public function createSchema(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->createSchema($inputs);
    }

    public function changeSchema(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->changeSchema($inputs);
    }

    public function dropSchema(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->dropSchema($inputs);
    }

    public function createClient(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->createClient($inputs);
    }

    public function showClient(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->showClient($inputs);
    }

    public function createClientUser(UserInput $user)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->createClientUser($user);
    }

    public function getClientUserByTenant(UserInput $user)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);

        return $this->repository->getClientUserByTenant($user);
    }
}
