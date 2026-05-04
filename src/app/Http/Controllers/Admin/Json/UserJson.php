<?php

namespace App\Http\Controllers\Admin\Json;

use App\Http\Controllers\Controller;
use App\Http\Inputs\Admin\UserInput;
use App\Http\Interfaces\Admin\Back\Json\UserInterface;
use App\Http\Services\Admin\Back\Json\UserService;
use App\Models\Tenant\Back\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

/**
 * Class UserJson
 *
 * Controller responsible for managing user records across tenants.
 */
class UserJson extends Controller
{
    /**
     * Request instance
     */
    private Request $request;

    private UserService $service;

    private UserInterface $interface;

    /**
     * Inject Request dependency
     */
    public function __construct(Request $request, UserService $service, UserInterface $interface)
    {
        $this->request = $request;
        $this->service = $service;
        $this->interface = $interface;
    }

    /**
     * Get all users with optional search filtering.
     *
     * @return JsonResponse
     */
    public function get_all(Request $request)
    {
        $input = UserInput::fromArray($request->all());
        $data = $this->service->get_all($input);

        return $this->interface->get_all($request, $data);
    }

    /**
     * Get a single user by ID.
     *
     * @param  int  $user_id
     * @return JsonResponse
     */
    public function get_one(Request $request, $user_id)
    {
        $input = new UserInput;
        $input->id = $user_id;

        $result = $this->service->get_one($input);

        return $this->interface->get_one($request, $result);
    }

    /**
     * Store a new user into the database.
     */
    public function store(Request $request): JsonResponse
    {
        $input = UserInput::fromArray($request->all());

        $validator = Validator::make($request->all(), [
            'login_id' => 'required|string|min:1|unique:users,login_id',
            'password' => 'required|string|min:8|regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).+$/',
            'user_name' => 'required|string|min:1',
        ]);

        if ($validator->fails()) {
            return json_send(JsonResponse::HTTP_OK, $validator->errors()->all(), 'error');
        }

        // Use service to handle storing logic
        $result = $this->service->store($input);

        return $this->interface->store($request, $result);
    }

    /**
     * Update a user record by ID.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $input = UserInput::fromArray($request->all());
        $input->id = $id;

        $validator = Validator::make($request->all(), [
            'login_id' => 'required|string|min:1|unique:users,login_id,'.$id,
            'password' => 'required|string|min:1',
            'user_name' => 'required|string|min:1',
        ]);

        if ($validator->fails()) {
            return json_send(JsonResponse::HTTP_OK, $validator->errors()->all(), 'error');
        }

        $result = $this->service->update($input);

        return $this->interface->update($request, $id, $result);
    }

    /**
     * Delete one or more users by ID(s).
     */
    public function destroy(Request $request): JsonResponse
    {
        $input = UserInput::fromArray($request->all());

        $result = $this->service->destroy($input);

        return $this->interface->destroy($request, $result);
    }

    /**
     * Get current guard name
     * 現在のガード名を取得
     *
     * @return string
     */
    public static function getCurrentGuard()
    {
        $guards = ['tenants', 'sanctum', 'web', 'admin_web', 'admin_api', 'tenants_front', 'sanctum_front'];

        foreach ($guards as $guard) {
            if (Auth::guard($guard)->check()) {
                return $guard;
            }
        }

        return config('auth.defaults.guard');
    }
}
