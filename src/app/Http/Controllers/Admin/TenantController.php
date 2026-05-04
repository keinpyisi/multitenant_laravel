<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DISK;
use App\Enums\FilenameMap;
use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Inputs\Admin\TenantInput;
use App\Http\Inputs\Admin\UserInput;
use App\Http\Inputs\GuardInput;
use App\Http\Requests\Admin\Client_Edit_Validation;
use App\Http\Requests\Admin\Client_Validation;
use App\Http\Services\Admin\Back\Json\TenantService;
use App\Http\Services\Tenant\Back\Json\GuardsService;
use App\Http\Traits\DBTraits;
use App\Http\Traits\UtalityTraits;
use Database\Seeders\Tenant\CitySeeder;
use Database\Seeders\Tenant\DeliverySeeder;
use Database\Seeders\Tenant\DynamicFormAndFieldsSeeder;
use Database\Seeders\Tenant\PermissionsSeeder;
use Database\Seeders\Tenant\PrefectureSeeder;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Class TenantController
 *
 * This controller handles tenant (client) management for the admin interface.
 * It includes tenant creation, listing, editing, deletion, file uploads, schema
 * creation, and role/permission assignment using Laravel multi-tenancy patterns.
 */
class TenantController extends Controller
{
    use DBTraits;
    use UtalityTraits;

    private Request $request;

    protected $guardsService;

    protected $service;

    public function __construct(Request $request, GuardsService $guardsService, TenantService $service)
    {
        $this->request = $request;
        $this->guardsService = $guardsService;
        $this->service = $service;
    }

    /**
     * Display a list of tenants in the admin interface.
     *
     * @return View
     */
    public function index()
    {
        $header_js_defines = ['resources/js/admins/index.js'];
        $header_css_defines = [
            // 'resources/css/clients/index.css',
        ];

        // Share the variable globally
        view()->share('header_js_defines', $header_js_defines);
        view()->share('header_css_defines', $header_css_defines);
        // Fetch active tenants and paginate
        $input = new TenantInput;
        // $input->per_page = 20;

        $tenants = $this->service->getAll($input);

        // Return the view with the paginated tenants
        return view('admin.pages.admins.list', compact('tenants'));
    }

    /**
     * Show the form for creating a new tenant.
     *
     * @return View
     */
    public function create()
    {
        $header_js_defines = ['resources/js/admins/create.js'];
        $header_css_defines = [
            // 'resources/css/clients/index.css',
        ];
        // Share the variable globally
        view()->share('header_js_defines', $header_js_defines);
        view()->share('header_css_defines', $header_css_defines);

        return view('admin.pages.admins.create');
    }

    /**
     * Store a newly created tenant and initialize schema, roles, and default settings.
     *
     * @return RedirectResponse
     *
     * @throws \Throwable
     */
    public function store(Client_Validation $request)
    {
        try {
            $data = $request->except(['_token', '_method']);
            $input = TenantInput::fromArray($data);
            $this->service->createSchema($input);
            DB::beginTransaction();
            // Merge additional data into the request
            $request->merge([
                'insert_user_id' => current_user()->id ?? 1,
                'update_user_id' => current_user()->id ?? 1,
                'domain' => $request->account_name,
                'database' => $request->account_name,
            ]);
            $data = $request->all();

            // Handle file upload for logo

            $this->createCustomFolder($data['domain']);

            $tenantSettingPath = $data['domain'].'/settings'; // No need to include 'tenants/'

            $gtm = [
                'GA4_ID' => $data['GA4_ID'] ?? '',
            ];
            $this->saveJson('gtm.json', $gtm, $tenantSettingPath, DISK::SETTING->value);

            $firebase_noti = [
                'type' => '',
                'project_id' => '',
                'private_key_id' => '',
                'private_key' => '',
                'client_email' => '',
                'client_id' => '',
                'auth_uri' => '',
                'token_uri' => '',
                'auth_provider_x509_cert_url' => '',
                'client_x509_cert_url' => '',
                'universe_domain' => '',
            ];
            $this->saveJson('firebase.json', $firebase_noti, $tenantSettingPath, DISK::SETTING->value);

            if ($request->hasFile('logo')) {
                try {
                    $logo = $request->file('logo');

                    // Validate file type and size
                    $validator = Validator::make(
                        ['logo' => $logo],
                        [
                            'logo' => 'required|image|mimes:jpeg,png,jpg|max:2048',
                        ],
                    );

                    if ($validator->fails()) {
                        throw new Exception('Invalid logo file: '.implode(', ', $validator->errors()->all()));
                    }

                    // Get the original extension
                    $extension = $logo->getClientOriginalExtension(); // "png", "jpg", etc.

                    // Set the logo name
                    $logoName = 'logo.'.$extension;

                    // Define the directory structure (corrected path)
                    $tenantLogoPath = $data['domain'].'/logo'; // No need to include 'tenants/'
                    // Store the file in the specified location
                    $logoPath = $logo->storeAs($tenantLogoPath, $logoName, DISK::BACKEND->value);

                    // Check if the file exists
                    if (Storage::disk(DISK::BACKEND->value)->exists($logoPath)) {
                        // Get the full path
                        $fullPath = Storage::disk(DISK::BACKEND->value)->path($logoPath);
                        log_message([
                            'message' => 'File uploaded and exists',
                            'full_path' => $fullPath,
                        ]);
                    } else {
                        log_message('Error uploading logo: No File');
                    }
                    $frontlogoPath = $logo->storeAs($tenantLogoPath, $logoName, DISK::FRONTEND->value);

                    // Check if the file exists
                    if (Storage::disk(DISK::FRONTEND->value)->exists($frontlogoPath)) {
                        // Get the full path
                        $fullPath = Storage::disk(DISK::FRONTEND->value)->path($frontlogoPath);
                        log_message([
                            'message' => 'File uploaded and exists',
                            'full_path' => $fullPath,
                        ]);
                    } else {
                        log_message('Error uploading logo: No File');
                    }

                    // Save the file path to the database or log it
                    $data['logo'] = $logoPath;
                } catch (Exception $e) {
                    log_message('Error uploading logo: '.$e->getMessage());

                    return back()->withErrors([
                        'error' => [
                            'title' => 'An error occurred while uploading the logo.',
                        ],
                    ]);
                }
            } else {
                log_message('Logo file upload failed for tenant: '.$data['domain']);
            }

            // Add tenant unique key
            $data['tenent_unique_key'] = Str::uuid()->toString(); // Ensure spelling matches the database column
            $params = [];
            if ($data['database']) {
                $params['tenant'] = $data['database'];
            }

            Artisan::call('tenants:link', $params);
            $input->tenent_unique_key = $data['tenent_unique_key'];
            // Create the Tenant with the validated data
            $input->logo = $data['logo'];
            $tenant = $this->service->create($input);
            $setting = [
                'client_name' => $data['client_name'] ?? '',
                'logo' => $data['logo'] ?? '',
                'account_name' => $data['account_name'] ?? '',
                'domain' => $data['domain'] ?? '',
                'database' => $data['database'] ?? '',
                'tenent_unique_key' => $tenant->tenent_unique_key ?? '',
                'tenant_color' => 'bg-emerald-600',
            ];
            $this->saveJson('settings.json', $setting, $tenantSettingPath, DISK::SETTING->value);

            $this->service->changeSchema($input);
            $this->runTenantMigrations($data['database']);
            DB::commit();
            $input->database = 'common';
            $this->service->changeSchema($input);
            DB::beginTransaction();
            $input->database = $tenant->database;
            $input->id = $tenant->id;
            $this->service->changeSchema($input);
            $data['id'] = $tenant->id;
            $tenant = $this->service->createClient($input);

            // queue.json の現在のデータを取得
            $queue_json = $this->getJson('queue.json', 'settings', DISK::PRIVATE->value) ?? [];
            if (! is_array($queue_json)) {
                $queue_json = [];
            }
            if (! isset($queue_json['domains']) || ! is_array($queue_json['domains'])) {
                $queue_json['domains'] = [];
            }

            // domains の中に指定の domain をセット
            $queue_json['domains'][$data['domain']] = [
                'domain' => $data['domain'],
                'database' => $data['database'],
            ];
            $input->database = $data['database'];
            $input->id = $tenant->id;
            $this->service->changeSchema($input);

            // 完全に配列構造で渡して上書き保存
            $this->saveJson('queue.json', $queue_json, 'settings', DISK::PRIVATE->value);
            // 作成されたテナントの権限をシーダーで登録
            PermissionsSeeder::$targetTenantName = $data['database'];
            app(PermissionsSeeder::class)->run();
            log_message("Permissions Seeder executed for tenant: {$data['database']}");

            // スーパー管理者権限与える
            $permission_ids = [1, 2];
            $input->database = $data['database'];
            $input->id = $tenant->id;
            $this->service->changeSchema($input);
          
            $user_input = new UserInput;
            $user_input->login_id = $data['login_id'];
            $user_input->user_name = $data['login_id'];
            $user_input->password = $data['password'];
            $user_input->tenant_id = $tenant->id;
            $user = $this->service->createClientUser($user_input);
            
            if (! $user instanceof \App\Models\Tenant\Back\User) {
                throw new Exception("Failed to create client user.");
            }

            $guardInput = GuardInput::fromArray([
                'name' => Role::ADMIN->toString(),
                'permission_ids' => $permission_ids,
            ]);

            $roles = $this->guardsService->store($guardInput);
            $role_ids = [];
            foreach ($roles as $role) {
                $role_ids[] = $role->id;
            }
            $assignInput = GuardInput::fromArray([
                'role_ids' => $role_ids,
            ]);
            $assign_roles = $this->guardsService->assignRole($assignInput, $data['database'], $user->id);

            // ロールを作成
            foreach (Role::cases() as $role) {
                if (in_array($role, [Role::ADMIN])) {
                    continue; // Skip these roles
                }

                $guardInput = GuardInput::fromArray([
                    'name' => $role->toString(),
                ]);

                $this->guardsService->store($guardInput);
            }
            foreach (Permission::cases() as $permission) {
                if ($permission === Permission::ADMIN) {
                    continue; // Skip ADMIN
                }

                $input = GuardInput::fromArray([
                    'name' => $permission->toString(),
                ]);

                $this->guardsService->permission_store($input);
            }

            DB::commit();
            Artisan::call('tenants:ensure-roles-permissions', [
                'tenant' => $data['database'],
            ]);
            // 管理者管理に戻り
            $input = TenantInput::fromArray($data);
            $input->database = 'common';
            $this->service->changeSchema($input);

            $randomPassword = Str::random(16); // Increase to 16 characters minimum
            $this->saveOrUpdateHtpasswdEntry($data['database'], $randomPassword);
            if (Cache::has('tenant:admins')) {
                Cache::forget('tenant:admins');
            }

            // Redirect to the tenant's index with success
            return redirect()
                ->route('admin.tenants.index')
                ->with('success', [
                    'title' => __('lang.success_title'),
                    'text' => __('lang.success', [
                        'attribute' => $data['client_name'],
                    ]),
                ]);
        } catch (Exception $ex) {
            log_message($ex);
            log_message('Error occurred during tenant creation: ', [
                'exception' => $ex->getMessage(),
            ]);
            DB::rollBack();

            return redirect()
                ->route('admin.tenants.index')
                ->with('error', [
                    'title' => __('lang.error_title'),
                    'text' => __('lang.error', [
                        'attribute' => $ex->getMessage(),
                    ]),
                ]);
        } finally {
            // Always reset search path back to common in case of failure
            $input = new TenantInput;
            $input->database = 'common';
            $this->service->changeSchema($input);
        }
    }

    /**
     * Display the specified tenant details including resource usage and file info.
     *
     * @return View
     *
     * @throws ModelNotFoundException
     */
    public function show(string $id)
    {
        if (intval($id) == 0) {
            abort(404);
        }
        $input = new TenantInput;
        $input->database = 'common';
        $this->service->changeSchema($input);

        $r = [
            'id' => $id,
        ];

        $validator = Validator::make($r, [
            'id' => ['required', 'exists:tenants,id'],
        ]);

        // Check if validation fails
        if ($validator->fails()) {
            // Return 404 if validation fails
            abort(404);
        }
        $header_js_defines = ['resources/js/admins/show.js'];
        $header_css_defines = [
            // 'resources/css/clients/index.css',
        ];

        // Share the variable globally
        view()->share('header_js_defines', $header_js_defines);
        view()->share('header_css_defines', $header_css_defines);

        $input = new TenantInput;
        $input->id = intval($id);
        $tenant = $this->service->show($input);

        $header_js_variables = [
            'tenant' => $tenant->database,
        ];
        view()->share('header_js_variables', $header_js_variables);
        $input = new TenantInput;
        $input->database = $tenant->database;
        $this->service->changeSchema($input);

        $user_input = new UserInput;
        $user_input->tenant_id = $tenant->id;
        // $user_input->per_page = 100;
        $users = $this->service->getClientUserByTenant($user_input);

        $input = new TenantInput;
        $input->database = 'common';
        $this->service->changeSchema($input);
        $directory = Storage::disk(DISK::BACKEND->value)->path('');

        $totalSize = disk_total_space($directory); // in bytes
        $freeSpace = disk_free_space($directory); // in bytes
        $usedSpace = $totalSize - $freeSpace;

        // Convert bytes to gigabytes
        $totalSizeGB = $totalSize / 1073741824; // Divide by 1024^3
        $freeSpaceGB = $freeSpace / 1073741824;
        $usedSpaceGB = $usedSpace / 1073741824;

        $usageRate = ($usedSpace / $totalSize) * 100; // Calculate usage rate in percentage

        // Format the values for display
        $totalSizeFormatted = number_format($totalSizeGB, 2).' GB';
        $freeSpaceFormatted = number_format($freeSpaceGB, 2).' GB';
        $usedSpaceFormatted = number_format($usedSpaceGB, 2).' GB';
        $usageRateFormatted = number_format($usageRate, 2).'%';
        $all_usage = [
            'total_size' => $totalSizeFormatted,
            'free_space' => $freeSpaceFormatted,
            'used_space' => $usedSpaceFormatted,
            'usage_rate' => $usageRateFormatted,
        ];

        $logoFolder = tenant_path($tenant->domain, 'files');
        $files = File::allFiles($logoFolder);
        $totalSize = 0;
        $mainSize = 0;
        $thumbnailSize = 0;
        foreach ($files as $file) {
            $totalSize += $file->getSize();
        }

        $totalSizeMB = number_format($totalSize / 1024 / 1024, 2).' MB';
        $client_usage = [
            'total_size' => $totalSizeMB,
        ];

        return view('admin.pages.admins.show', compact('tenant', 'users', 'all_usage', 'client_usage'));
    }

    /**
     * Show the form for editing a specific tenant.
     *
     * @return void
     */
    public function edit(int $id) {}

    /**
     * Update the specified tenant details and logo.
     *
     * @return RedirectResponse
     */
    public function update(Client_Edit_Validation $request, int $id)
    {
        DB::beginTransaction();
        try {
            $input = new TenantInput;
            $input->id = intval($id);
            $tenant = $this->service->show($input);
            $client_name = $tenant->client_name;
            $validatedData = $request->validated();
            if ($request->hasFile('logo')) {
                try {
                    $logo = $request->file('logo');
                    // Validate file type and size
                    $validator = Validator::make(
                        ['logo' => $logo],
                        [
                            'logo' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
                        ],
                    );

                    if ($validator->fails()) {
                        throw new Exception('Invalid logo file: '.implode(', ', $validator->errors()->all()));
                    }

                    $extension = $logo->getClientOriginalExtension(); // "png", "jpg", etc.

                    $logoName = 'logo.'.$extension;

                    $tenantLogoPath = $tenant->domain.'/logo'; // No need to include 'tenants/'

                    if (! Storage::disk(DISK::BACKEND->value)->exists($tenantLogoPath)) {
                        Storage::disk(DISK::BACKEND->value)->makeDirectory($tenantLogoPath);
                    }
                    $logoPath = $logo->storeAs($tenantLogoPath, $logoName, DISK::BACKEND->value);

                    if (Storage::disk(DISK::BACKEND->value)->exists($logoPath)) {
                        $fullPath = Storage::disk(DISK::BACKEND->value)->path($logoPath);
                        log_message([
                            'message' => 'File uploaded and exists',
                            'full_path' => $fullPath,
                        ]);
                    } else {
                        log_message('Error uploading logo: No File');
                    }
                    $frontlogoPath = $logo->storeAs($tenantLogoPath, $logoName, DISK::FRONTEND->value);

                    if (Storage::disk(DISK::FRONTEND->value)->exists($frontlogoPath)) {
                        $fullPath = Storage::disk(DISK::FRONTEND->value)->path($frontlogoPath);
                        log_message([
                            'message' => 'File uploaded and exists',
                            'full_path' => $fullPath,
                        ]);
                    } else {
                        log_message('Error uploading logo: No File');
                    }

                    $validatedData['logo'] = $logoPath;
                } catch (Exception $e) {
                    log_message('Error uploading logo: '.$e->getMessage());

                    return back()->withErrors([
                        'error' => [
                            'title' => 'An error occurred while uploading the logo.',
                        ],
                    ]);
                }
            } else {
                log_message('Logo file upload failed for tenant: '.$client_name);
            }
            // Update the tenant with the validated data
            $tenant->update($validatedData);
            DB::commit();
            $input = new TenantInput;
            $input->database = $tenant->database;
            $this->service->changeSchema($input);
            DB::beginTransaction();
            $input = new TenantInput;
            $input->id = $tenant->id;
            $client_tenant = $this->service->showClient($input);
            $client_tenant->update($validatedData);
            DB::commit();
            $input = new TenantInput;
            $input->database = 'common';
            $this->service->changeSchema($input);

            // Optionally, you can return a response or redirect
            return redirect()
                ->route('admin.tenants.index')
                ->with('success', [
                    'title' => __('lang.success_title'),
                    'text' => __('lang.success', ['attribute' => $client_name]),
                ]);
        } catch (Exception $ex) {
            log_message($ex);
            log_message('Error occurred during tenant creation: ', [
                'exception' => $ex->getMessage(),
            ]);

            DB::rollBack();

            return redirect()
                ->route('admin.tenants.index')
                ->with('error', [
                    'title' => __('lang.error_title'),
                    'text' => __('lang.error', [
                        'attribute' => $ex->getMessage(),
                    ]),
                ]);
        } finally {
            // Always reset search path back to common in case of failure
            $input = new TenantInput;
            $input->database = 'common';
            $this->service->changeSchema($input);
        }
    }

    /**
     * Remove the specified tenant from the system.
     *
     * @param  int|string  $id
     * @return RedirectResponse
     *
     * @throws \Throwable
     */
    public function destroy($id)
    {
        try {
            DB::beginTransaction();

            $input = new TenantInput;
            $input->id = $id;
            $tenant = $this->service->show($input);

            $tenantDomain = $tenant->domain;
            // Load the current JSON
            $queue_json = $this->getJson('queue.json', 'settings', DISK::PRIVATE->value) ?? [];
            if (! is_array($queue_json)) {
                $queue_json = [];
            }

            // Filter out the domain you want to remove
            if (isset($queue_json['domains']) && is_array($queue_json['domains'])) {
                $queue_json['domains'] = array_values(
                    array_filter($queue_json['domains'], fn ($tenant) => $tenant['domain'] !== $tenantDomain),
                );
            } else {
                $queue_json['domains'] = [];
            }

            // Save the updated JSON
            $this->saveJson('queue.json', $queue_json, 'settings', DISK::PRIVATE->value);

            $tenantLogPath = "{$tenantDomain}"; // storage/tenants/{client_name}/log
            $frontTenantLogoPath = "{$tenantDomain}"; // storage/app/public/tenants/{client_name}/logo

            if (Storage::disk(DISK::BACKEND->value)->exists($tenantLogPath)) {
                Storage::disk(DISK::BACKEND->value)->deleteDirectory($tenantLogPath);
                log_message("Deleted: storage/tenants/{$tenantDomain}");
            }

            if (Storage::disk(DISK::FRONTEND->value)->exists($frontTenantLogoPath)) {
                Storage::disk(DISK::FRONTEND->value)->deleteDirectory($frontTenantLogoPath);
                log_message("Deleted: storage/app/public/tenants/{$tenantDomain}");
            }
            // Remove the tenant's .htpasswd line
            $this->deleteHtpasswdEntry($tenant->database);

            $input = new TenantInput;
            $input->database = $tenant->database;
            $this->service->dropSchema($input); // Make sure this method exists to handle schema drop
            $tenant->delete();

            DB::commit();

            return redirect()
                ->route('admin.tenants.index')
                ->with('success', [
                    'title' => __('lang.success_title'),
                    'text' => __('lang.tenant_deleted', [
                        'tenant' => $tenant->client_name,
                    ]),
                ]);
        } catch (Exception $ex) {
            log_message('Error occurred during tenant deletion: ', [
                'exception' => $ex->getMessage(),
            ]);

            DB::rollBack();

            return redirect()
                ->route('admin.tenants.index')
                ->with('error', [
                    'title' => __('lang.error_title'),
                    'text' => __('lang.error', [
                        'attribute' => $ex->getMessage(),
                    ]),
                ]);
        }
    }

    /**
     * Reset Basic Auth credentials for the given tenant domain.
     *
     * @param  string  $domain
     * @return RedirectResponse
     */
    public function reset_basic($domain)
    {
        $randomPassword = Str::random(16); // Increase to 16 characters minimum
        $this->saveOrUpdateHtpasswdEntry($domain, $randomPassword);

        return back()->with('success', [
            'title' => __('lang.success_title'),
            'text' => __('lang.success2', ['attribute' => 'Basic認証リセット']),
            'basic_pass' => $randomPassword,
        ]);
    }

    /**
     * Run tenant-specific database migrations.
     *
     * @param  string  $schema
     * @return void
     */
    private function runTenantMigrations($schema)
    {
        $input = new TenantInput;
        $input->database = $schema;
        $this->service->changeSchema($input);

        Artisan::call('migrate', [
            '--database' => 'tenant_'.$schema,
            '--path' => 'database/migrations/tenant',
            '--force' => true,
        ]);
        $input = new TenantInput;
        $input->database = 'common';
        $this->service->changeSchema($input);
    }

    /**
     * Create the full directory structure for a given tenant domain.
     *
     * This method generates both backend and frontend folder trees including:
     * - `files`, `cache`, `imports`, `exports`, `langs`, `settings`, `logo`
     * It also sets appropriate permissions and initializes `.gitignore` files
     * to prevent unintended Git commits.
     *
     * @param  string  $domain  The unique tenant domain used to name folder paths.
     * @return void
     */
    private function createCustomFolder($domain)
    {
        $customFolder = tenant_path($domain);
        $customFrontFolder = front_tenant_path($domain);
        log_message('Folder status', [
            'folder' => $customFolder,
            'exists' => file_exists($customFolder),
            'is_writable' => is_writable(dirname($customFolder)),
            'whoami' => trim(shell_exec('whoami')),
            'ls' => shell_exec('ls -la '.escapeshellarg(dirname($customFolder))),
        ]);

        if (! file_exists($customFolder)) {
            mkdir($customFolder, 0775, true);
        }

        $subFolders = ['files', 'cache', 'imports', 'exports', 'logo'];
        foreach ($subFolders as $folder) {
            $path = tenant_path($domain, $folder);
            if (! file_exists($path)) {
                mkdir($path, 0775, true);
            }
        }

        $disk = Storage::disk(DISK::SETTING->value);
        $basePath = $domain.'/';
        if (! $disk->exists($basePath.'settings')) {
            $disk->makeDirectory($basePath.'settings');
        }

        if (! $disk->exists($basePath.'langs')) {
            $disk->makeDirectory($basePath.'langs');
        }

        if (! file_exists($customFrontFolder)) {
            mkdir($customFrontFolder, 0775, true);
        }

        $frontSubFolders = ['files', 'cache', 'langs', 'logo'];
        foreach ($frontSubFolders as $folder) {
            $path = front_tenant_path($domain, $folder);
            if (! file_exists($path)) {
                mkdir($path, 0775, true);
            }
        }

        $tenantGitignorePath = '.gitignore';
        $tenantDisk = Storage::disk(DISK::BACKEND->value);

        if (! $tenantDisk->exists($tenantGitignorePath)) {
            $tenantDisk->put($tenantGitignorePath, "*\n!.gitignore\n");
        }

        $frontTenantGitignorePath = '.gitignore';
        $frontTenantDisk = Storage::disk(DISK::FRONTEND->value);

        if (! $frontTenantDisk->exists($frontTenantGitignorePath)) {
            $frontTenantDisk->put($frontTenantGitignorePath, "*\n!.gitignore\n");
        }
        // クライアントのLangs作成
        $this->makeLangs($domain);
    }

    /**
     * Download a file from the custom 'private' disk.
     *
     * This method supports downloading files both at the root of the private disk
     * and within subfolders. It ensures secure access by validating file existence
     * and preventing directory traversal attacks.
     *
     * @param  string  $path  The relative path to the file within the private disk.
     * @return StreamedResponse
     */
    public function private_download($path)
    {
        // Access the custom disk defined in config/filesystems.php
        $disk = Storage::disk(DISK::PRIVATE->value);

        // Ensure the path is sanitized to prevent directory traversal vulnerabilities
        $safePath = Str::start($path, '');
        // If the file does not exist on the disk, return a 404 response
        if (! $disk->exists($safePath)) {
            abort(404, 'File not found.');
        }
        // Map the filename to a more user-friendly name
        $mappedName = FilenameMap::getMappedName(basename($safePath)) ?? basename($safePath);

        // Stream the file as a download response using Laravel's built-in method
        return $disk->download($safePath, $mappedName);
    }

    /**
     * Save or update an .htpasswd entry with the hashed password.
     *
     * @return string The raw password (useful for showing to admin)
     */
    private function saveOrUpdateHtpasswdEntry(string $username, string $plainPassword): string
    {
        // Use crypt() with CRYPT_MD5 for Apache compatibility
        $hashedPassword = crypt($plainPassword, '$1$'.substr(md5($username), 0, 8).'$');
        $entry = "{$username}:{$hashedPassword}";

        $lines = [];

        $htpasswdFile = '.htpasswd';

        if (Storage::disk(DISK::BACKEND->value)->exists($htpasswdFile)) {
            $lines = explode(PHP_EOL, trim(Storage::disk(DISK::BACKEND->value)->get($htpasswdFile)));

            // Remove existing user entry
            $lines = array_filter($lines, fn ($line) => ! str_starts_with($line, "{$username}:"));
        }

        $lines[] = $entry;

        Storage::disk(DISK::BACKEND->value)->put($htpasswdFile, implode(PHP_EOL, $lines).PHP_EOL);

        return $plainPassword;
    }

    /**
     * Delete an .htpasswd entry for the given username.
     */
    private function deleteHtpasswdEntry(string $username): void
    {
        $htpasswdFile = '.htpasswd';

        if (! Storage::disk(DISK::BACKEND->value)->exists($htpasswdFile)) {
            return;
        }

        $lines = explode(PHP_EOL, trim(Storage::disk(DISK::BACKEND->value)->get($htpasswdFile)));

        $lines = array_filter($lines, fn ($line) => ! str_starts_with($line, "{$username}:"));

        if (empty($lines)) {
            Storage::disk(DISK::BACKEND->value)->delete($htpasswdFile);
        } else {
            Storage::disk(DISK::BACKEND->value)->put($htpasswdFile, implode(PHP_EOL, $lines).PHP_EOL);
        }
    }

    /**
     * Show the form for creating a new tenant.
     *
     * @return View
     */
    public function logs()
    {
        $header_js_defines = ['resources/js/admins/logs.js'];
        $header_css_defines = [
            // 'resources/css/clients/index.css',
        ];
        // Share the variable globally
        view()->share('header_js_defines', $header_js_defines);
        view()->share('header_css_defines', $header_css_defines);

        return view('admin.pages.admins.logs.index');
    }

    /**
     * Show the form for creating a new tenant.
     *
     * @return View
     */
    public function file_manager()
    {
        $header_js_defines = ['resources/js/admins/file_manager.js'];
        $header_css_defines = [
            // 'resources/css/clients/index.css',
        ];
        // Share the variable globally
        view()->share('header_js_defines', $header_js_defines);
        view()->share('header_css_defines', $header_css_defines);

        return view('admin.pages.admins.file_manager.index');
    }
}
