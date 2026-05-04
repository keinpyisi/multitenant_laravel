<?php

namespace App\Http\Repositories\Admin\Back\Json;

use App\Http\Inputs\Admin\TenantInput;
use App\Http\Inputs\Admin\UserInput;
use App\Http\Traits\DBTraits;
use App\Models\Base\Tenant;
use App\Models\Tenant\Back\User;
use App\Models\Tenant\Tenant as Client_Tenant;
use App\Support\PerformanceProfiler;
use Exception;
use Illuminate\Support\Facades\DB;

class TenantRepository
{
    use DBTraits;

    public function getAll(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        // Avoid redundant DB query
        $this->changeDB('common');
        $tenants = Tenant::activeWith();

        if (! empty($inputs->data)) {
            $searchTerm = $inputs->data;
            $tenants->where(function ($q) use ($searchTerm) {
                $q->where('client_name', 'like', "%{$searchTerm}%")->orWhere('account_name', 'like', "%{$searchTerm}%");
            });
        }

        return $tenants->paginate($inputs->per_page);
    }

    public function create(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $tenant = Tenant::create($inputs->toArray());

        return $tenant;
    }

    public function show(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $tenant = Tenant::findOrFail($inputs->id);

        return $tenant;
    }

    /**
     * Create a PostgreSQL schema for a new tenant.
     *
     * @param  string  $name
     */
    public function createSchema(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        // Validate schema name
        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $inputs->database)) {
            throw new Exception("Invalid schema name: {$inputs->database}");
        }

        // Check for existing schema
        $exists = DB::selectOne(
            '
      SELECT schema_name FROM information_schema.schemata WHERE schema_name = ?
    ',
            [$inputs->database],
        );

        if ($exists) {
            throw new Exception("Schema '{$inputs->database}' already exists.");
        }

        // Create schema
        $success = DB::statement("CREATE SCHEMA \"{$inputs->database}\"");

        return $success;
    }

    /**
     * Change a PostgreSQL schema for a new tenant.
     *
     * @param  string  $name
     */
    public function changeSchema(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $this->changeDB($inputs->database);

        return true;
    }

    public function dropSchema(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        DB::statement("DROP SCHEMA IF EXISTS {$inputs->database} CASCADE");

        return true;
    }

    public function createClient(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $tenant = Client_Tenant::create($inputs->toArray());

        return $tenant;
    }

    public function showClient(TenantInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        // Poastgres Always make Tenant Record as 1
        $tenant = Client_Tenant::findOrFail(1);
        log_message($inputs);

        return $tenant;
    }

    public function createClientUser(UserInput $user)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $user = User::create([
            'login_id' => $user->login_id,
            'user_name' => $user->user_name,
            // 'name' => $user->user_name,
            'password' => $user->password, // Hash the password
            // 'tenant_id' => $user->tenant_id,
        ]);

        return $user;
    }

    public function getClientUserByTenant(UserInput $user)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $users = User::where('tenant_id', $user->tenant_id);

        if (! empty($user->data)) {
            $searchTerm = $user->data;
            $users->where(function ($q) use ($searchTerm) {
                $q->where('client_name', 'like', "%{$searchTerm}%")->orWhere('account_name', 'like', "%{$searchTerm}%");
            });
        }

        return $users->paginate($user->per_page);
    }
}
