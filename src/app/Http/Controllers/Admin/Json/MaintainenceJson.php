<?php

namespace App\Http\Controllers\Admin\Json;

use App\Http\Controllers\Controller;
use App\Http\Inputs\Admin\MaitainenceInput;
use App\Http\Interfaces\Admin\Back\Json\MaitainenceInterface;
use App\Http\Services\Admin\Back\Json\MaitainenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Class MaintainenceJson
 *
 * Controller responsible for handling maintenance configurations per tenant.
 */
class MaintainenceJson extends Controller
{
    /**
     * Request instance
     */
    private Request $request;

    /**
     * Maintenance service instance
     */
    private MaitainenceService $service;

    /**
     * Maintenance interface instance
     */
    private MaitainenceInterface $interface;

    /**
     * Constructor for dependency injection.
     */
    public function __construct(Request $request, MaitainenceService $service, MaitainenceInterface $interface)
    {
        $this->request = $request;
        $this->service = $service;
        $this->interface = $interface;
    }

    /**
     * Retrieve all tenant records with optional search term and pagination.
     *
     * @return JsonResponse
     */
    public function get_all(Request $request)
    {
        $input = MaitainenceInput::fromArray($request->all());
        $data = $this->service->get_all($input);

        return $this->interface->get_all($request, $data);
    }

    /**
     * Get maintenance modal HTML and existing JSON config for a given tenant.
     *
     * @param  string  $tenent_name
     * @return JsonResponse
     */
    public function get_one(Request $request, $tenent_name)
    {
        $input = new MaitainenceInput;
        $input->tenant_name = $tenent_name;

        $result = $this->service->get_one($input);

        return $this->interface->get_one($request, $result);
    }

    /**
     * Update or save maintenance settings as JSON for the specified tenant.
     *
     * @return JsonResponse
     */
    public function update(Request $request, string $tenant)
    {
        // Step 1: Validate input like you do for User
        $validator = Validator::make($request->all(), [
            'maintenance_term' => 'sometimes|nullable|string|regex:/\d{4}.*to.*\d{4}/',
            'allow_ip' => 'nullable|string',
            'front_site' => 'nullable|string',
            'back_site' => 'nullable|string',
            'front_main_message' => 'nullable|string',
            'back_main_message' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return json_send(JsonResponse::HTTP_UNPROCESSABLE_ENTITY, $validator->errors()->all(), 'error');
        }
        $inputData = array_merge($request->all(), ['tenant_name' => $tenant]);
        $input = MaitainenceInput::fromArray($inputData);

        $result = $this->service->update($input);

        return $this->interface->update($request, $result);
    }
}
