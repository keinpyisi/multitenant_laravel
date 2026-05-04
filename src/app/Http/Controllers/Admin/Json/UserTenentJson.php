<?php

namespace App\Http\Controllers\Admin\Json;

use App\Http\Controllers\Controller;
use App\Http\Inputs\Admin\UserTenentInput;
use App\Http\Interfaces\Admin\Back\Json\UserTenentInterface;
use App\Http\Services\Admin\Back\Json\UserTenantService;
use App\Models\Tenant\Back\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Class UserTenentJson
 *
 * Handles CRUD operations for tenant-specific users in a multi-tenant Laravel environment.
 */
class UserTenentJson extends Controller
{
    private UserTenantService $service;

    protected Request $request;

    private UserTenentInterface $interface;

    /**
     * Constructor
     */
    public function __construct(Request $request, UserTenentInterface $interface, UserTenantService $service)
    {
        $this->request = $request;
        $this->service = $service;
        $this->interface = $interface;
    }

    /**
     * Get all users from the tenant's schema.
     *
     * @return JsonResponse
     */
    public function get_all(Request $request)
    {
        $input = UserTenentInput::fromArray($request->all());
        $data = $this->service->get_all($input);

        return $this->interface->get_all($request, $data);
    }

    /**
     * Retrieve a single user by ID from the tenant schema.
     *
     * @param  int  $user_id
     * @return JsonResponse
     */
    public function get_one(Request $request, $user_id)
    {
        $input = UserTenentInput::fromArray($request->all());
        $input->id = $user_id;

        $result = $this->service->get_one($input);

        return $this->interface->get_one($request, $result);
    }

    /**
     * Create a new user in the tenant schema.
     *
     * @return JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'tenant' => 'required|string',
            'login_id' => 'required|string|min:1|unique:users,login_id',
            'password' => 'required|string|min:1',
            'user_name' => 'required|string|min:1',
        ]);

        if ($validator->fails()) {
            return json_send(JsonResponse::HTTP_OK, $validator->errors()->all(), 'error');
        }

        $input = UserTenentInput::fromArray($validator->validated());
        $result = $this->service->store($input);

        return $this->interface->store($request, $result);
    }

    /**
     * Update user data by ID in the tenant schema.
     *
     * @return JsonResponse
     */
    public function update(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'tenant' => 'required|string',
            'login_id' => 'required|string|min:1|unique:users,login_id,'.$id,
            'password' => 'required|string|min:1',
            'user_name' => 'required|string|min:1',
        ]);

        if ($validator->fails()) {
            return json_send(JsonResponse::HTTP_OK, $validator->errors()->all(), 'error');
        }

        $input = UserTenentInput::fromArray($validator->validated());
        $input->id = $id;

        $result = $this->service->update($input);

        return $this->interface->update($request, $result);
    }

    /**
     * Delete user(s) by ID(s) in the tenant schema.
     *
     * @return JsonResponse
     */
    public function destroy(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'tenant' => 'required|string',
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        if ($validator->fails()) {
            return json_send(JsonResponse::HTTP_OK, $validator->errors()->all(), 'error');
        }

        $input = UserTenentInput::fromArray($validator->validated());
        $result = $this->service->destroy($input);

        return $this->interface->destroy($request, $result);
    }

    /**
     * Reset and re-ensure roles & permissions for a tenant.
     */
    public function reset(Request $request)
    {
        try {
            // Artisan コマンドを呼び出し
            $exitCode = Artisan::call('tenants:ensure-roles-permissions', [
                'tenant' => $request->tenant,
            ]);

            // コマンドの出力を取得（ログ用/デバッグ用）
            $output = Artisan::output();

            if ($exitCode !== 0) {
                return response()->json(
                    [
                        'type' => 'error',
                        'message' => '権限リセットに失敗しました。',
                        'output' => $output,
                    ],
                    Response::HTTP_INTERNAL_SERVER_ERROR,
                );
            }

            return response()->json([
                'type' => 'success',
                'message' => '権限リセットが完了しました。',
                'output' => $output,
            ]);
        } catch (Throwable $e) {
            return response()->json(
                [
                    'type' => 'error',
                    'message' => '権限リセット処理中にエラーが発生しました。',
                    'error' => $e->getMessage(),
                ],
                Response::HTTP_INTERNAL_SERVER_ERROR,
            );
        }
    }
}
