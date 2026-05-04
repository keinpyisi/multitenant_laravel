<?php

namespace App\Http\Repositories\Admin\Back\Json;

use App\Http\Inputs\Admin\UserInput;
use App\Http\Traits\DBTraits;
use App\Models\Base\User;
use App\Support\PerformanceProfiler;
use Exception;
use Illuminate\Support\Facades\DB;

class UserRepositoy
{
    use DBTraits;

    /**
     * Get all users with optional search filtering.
     */
    public function get_all(UserInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            // Avoid redundant DB query
            $this->changeDB('common');

            $users = User::with(['updatedBy:id,user_name'])->select(
                'id',
                'login_id',
                'user_name',
                'update_user_id',
                'updated_at',
            );

            if (! empty($inputs->data)) {
                $searchTerm = $inputs->data;
                $users->where(function ($q) use ($searchTerm) {
                    $q->where('login_id', 'like', "%{$searchTerm}%")->orWhere('user_name', 'like', "%{$searchTerm}%");
                });
            }

            return $users->paginate(20);
        } catch (Exception $ex) {
            log_message('Error occurred during user data:', ['exception' => $ex->getMessage()]);

            return $ex;
        } finally {
            // Avoid redundant DB query
            $this->changeDB('common');
        }
    }

    /**
     * Get a single user by ID.
     */
    public function get_one(UserInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            // Avoid redundant DB query
            $this->changeDB('common');

            $user = User::with(['updatedBy:id,user_name'])
                ->select('id', 'login_id', 'user_name', 'update_user_id', 'updated_at')
                ->where('id', $inputs->id)
                ->first();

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
     * Store a new user into the database.
     */
    public function store(UserInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            // Avoid redundant DB query
            $this->changeDB('common');
            DB::beginTransaction();

            $user = User::create($inputs->toDatabaseArray());

            DB::commit();

            return $user;
        } catch (Exception $ex) {
            DB::rollBack();
            log_message('Error occurred during user creation:', ['exception' => $ex->getMessage()]);

            return $ex;
        } finally {
            // Avoid redundant DB query
            $this->changeDB('common');
        }
    }

    /**
     * Update a user record by ID.
     */
    public function update(UserInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            // Avoid redundant DB query
            $this->changeDB('common');
            DB::beginTransaction();
            $user = User::find($inputs->id);
            if (! $user) {
                return new Exception('User not found');
            }
            $user->update($inputs->toDatabaseArray());
            DB::commit();

            return $user;
        } catch (Exception $ex) {
            DB::rollBack();
            log_message('Error occurred during user update:', ['exception' => $ex->getMessage()]);

            return $ex;
        } finally {
            // Avoid redundant DB query
            $this->changeDB('common');
        }
    }

    /**
     * Delete one or more users by ID(s).
     */
    public function destroy(UserInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            // Avoid redundant DB query
            $this->changeDB('common');
            DB::beginTransaction();

            $deleted = User::destroy($inputs->ids ?? []);

            DB::commit();

            return $deleted;
        } catch (Exception $ex) {
            DB::rollBack();
            log_message('Error occurred during user deletion:', ['exception' => $ex->getMessage()]);

            return $ex;
        } finally {
            // Avoid redundant DB query
            $this->changeDB('common');
        }
    }
}
