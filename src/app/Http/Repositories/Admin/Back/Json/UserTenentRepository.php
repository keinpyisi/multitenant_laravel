<?php

namespace App\Http\Repositories\Admin\Back\Json;

use App\Http\Inputs\Admin\UserTenentInput;
use App\Http\Traits\DBTraits;
use App\Models\Tenant\Back\User;
use App\Support\PerformanceProfiler;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UserTenentRepository
{
    use DBTraits;

    /**
     * Get all users from the tenant's schema.
     */
    public function get_all(UserTenentInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            $this->changeDB($inputs->tenant);

            $users = User::select('id', 'login_id', 'user_name', 'tenant_id', 'updated_at');

            if (! empty($inputs->data)) {
                $searchTerm = $inputs->data;
                $users->where(function ($q) use ($searchTerm) {
                    $q->where('login_id', 'like', "%{$searchTerm}%")->orWhere('user_name', 'like', "%{$searchTerm}%");
                });
            }

            return $users->paginate(100);
        } catch (Exception $ex) {
            log_message('Error occurred during user data:', ['exception' => $ex->getMessage()]);

            return $ex;
        } finally {
            // Avoid redundant DB query
            $this->changeDB('common');
        }
    }

    /**
     * Retrieve a single user by ID from the tenant schema.
     */
    public function get_one(UserTenentInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            $this->changeDB($inputs->tenant);

            $user = User::select('id', 'login_id', 'user_name', 'tenant_id', 'updated_at')->where('id', $inputs->id)->first();

            return $user;
        } catch (Exception $ex) {
            log_message('Error occurred during user data:', ['exception' => $ex->getMessage()]);

            return $ex;
        } finally {
            // Avoid redundant DB query
            $this->changeDB('common');
        }
    }

    /**
     * Create a new user in the tenant schema.
     *
     * @param  Request  $request
     */
    public function store(UserTenentInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            $this->changeDB($inputs->tenant);
            DB::beginTransaction();

            // Store user directly using the input DTO
            $user = User::create([
                'login_id' => $inputs->login_id,
                'password' => $inputs->password,
                'user_name' => $inputs->user_name,
            ]);

            DB::commit();

            return $user;
        } catch (Exception $ex) {
            DB::rollBack();
            log_message('Error occurred during user creation:', ['exception' => $ex->getMessage()]);

            return $ex;
        }
    }

    /**
     * Update user data by ID in the tenant schema.
     */
    public function update(UserTenentInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            $this->changeDB($inputs->tenant);
            DB::beginTransaction();

            $user = User::find($inputs->id);

            if (! $user) {
                return new Exception('User not found');
            }

            $user->update([
                'login_id' => $inputs->login_id,
                'password' => $inputs->password,
                'user_name' => $inputs->user_name,
            ]);

            // Optional logout logic
            if (isset(Auth::user()->tenant_id)) {
                Auth::guard('tenant')->logout();
                session()->invalidate();
                session()->regenerateToken();

                $user->tokens->each(fn ($token) => $token->delete());

                log_message('User logged out after update.', ['user_id' => $inputs->id]);
            } else {
                log_message('Admin updated user, admin remains logged in.');
            }

            DB::commit();

            return $user;
        } catch (Exception $ex) {
            DB::rollBack();
            log_message('Error occurred during user update:', ['exception' => $ex->getMessage()]);

            return $ex;
        }
    }

    /**
     * Delete user(s) by ID(s) in the tenant schema.
     */
    public function destroy(UserTenentInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            $this->changeDB($inputs->tenant);
            DB::beginTransaction();

            $deleted = User::destroy($inputs->ids ?? []);

            DB::commit();

            return $deleted;
        } catch (Exception $ex) {
            DB::rollBack();
            log_message('Error occurred during user deletion:', ['exception' => $ex->getMessage()]);

            return $ex;
        }
    }
}
