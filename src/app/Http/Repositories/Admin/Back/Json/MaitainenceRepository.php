<?php

namespace App\Http\Repositories\Admin\Back\Json;

use App\Enums\DISK;
use App\Http\Inputs\Admin\MaitainenceInput;
use App\Http\Traits\DBTraits;
use App\Http\Traits\UtalityTraits;
use App\Models\Base\Tenant;
use App\Support\PerformanceProfiler;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;

class MaitainenceRepository
{
    use DBTraits;
    use UtalityTraits;

    /**
     * Retrieve all tenant records with optional search term and pagination.
     */
    public function get_all(MaitainenceInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            // Avoid redundant DB query
            $this->changeDB('common');
            $tenant = Tenant::activeWith(); // Check if 'data' is provided in the request and search both login_id and user_name
            if (! empty($inputs->data)) {
                $searchTerm = $inputs->data;
                $tenant->where(function ($q) use ($searchTerm) {
                    $q->where('client_name', 'like', '%'.$searchTerm.'%')
                        ->orWhere('account_name', 'like', '%'.$searchTerm.'%')
                        ->orWhere('note', 'like', '%'.$searchTerm.'%')
                        ->orWhere('tenent_unique_key', 'like', '%'.$searchTerm.'%');
                });
            }
            // Paginate the results
            $tenant = $tenant->paginate(20);

            return $tenant;
        } catch (Exception $ex) {
            log_message('Error occurred during tenant data: ', [
                'exception' => $ex->getMessage(),
            ]);

            return $ex;
        } finally {
            // Always reset search path back to common in case of failure
            // Avoid redundant DB query
            $this->changeDB('common');
        }
    }

    /**
     * Get maintenance modal HTML and existing JSON config for a given tenant.
     */
    public function get_one(MaitainenceInput $inputs)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        $bladePath = resource_path('views/admin/pages/admins/maintenance/model/tenent_maintainence_modal.blade.php');
        $ip = request()->header('X-Forwarded-For') ?? (request()->ip() ?? request()->getClientIp());
        // Check if the file exists
        if (File::exists($bladePath)) {
            // Read the raw HTML content of the Blade file
            $htmlContent = View::make('admin.pages.admins.maintenance.model.tenent_maintainence_modal', [
                'errors' => session('errors') instanceof MessageBag
                    ? session('errors')
                    : new MessageBag, // Fallback to empty MessageBag if it's not set
            ])->render();

            $settingPath = $inputs->tenant_name.'/files/_settings/';
            $jsonFileName = 'maintenance.json';
            $fullJsonPath = $settingPath.$jsonFileName;

            // Check if the maintenance.json file exists and read its contents
            $json_data = [];
            if (Storage::disk(DISK::BACKEND->value)->exists($fullJsonPath)) {
                try {
                    $existingJsonContent = Storage::disk(DISK::BACKEND->value)->get($fullJsonPath);
                    $json_data = json_decode($existingJsonContent, true);
                    $json_data['ip'] = $ip;

                    if (json_last_error() !== JSON_ERROR_NONE) {
                        log_message('Error decoding existing JSON: '.json_last_error_msg());
                        $json_data = [];
                    } else {
                        log_message('Existing maintenance settings loaded successfully');
                    }
                } catch (Exception $e) {
                    log_message('Error reading existing maintenance settings: '.$e->getMessage());

                    return $e;
                }
            }

            // Return the rendered HTML content as a JSON response
            return [
                'modal_html' => $htmlContent,
                'data' => $json_data,
            ];
        } else {
            return new Exception(
                json_encode([
                    'error' => 'Blade file not found',
                ]),
            );
        }
    }

    /**
     * Update or save maintenance settings as JSON for the specified tenant.
     */
    public function update(MaitainenceInput $input)
    {
        $profiler = PerformanceProfiler::trace(__METHOD__);
        try {
            log_message('Parsed MaintenanceInput:', $input->toArray());

            $jsonData = json_encode($input->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            $settingPath = "{$input->tenant_name}/files/_settings/";
            $jsonFileName = 'maintenance.json';

            $saved = Storage::disk(DISK::BACKEND->value)->put($settingPath.$jsonFileName, $jsonData);

            if (! $saved) {
                log_message('Failed to save maintenance.json');
            }

            return ['tenant' => $input->tenant_name];
        } catch (Exception $ex) {
            log_message('Maintenance update error', ['exception' => $ex->getMessage()]);

            return $ex;
        }
    }
}
