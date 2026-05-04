<?php

namespace App\Console\Commands\Tenant;

use App\Enums\Permission as PermissionEnum;
use App\Http\Inputs\GuardInput;
use App\Http\Services\Tenant\Back\Json\GuardsService;
use App\Http\Traits\UtalityTraits;
use App\Models\Base\Tenant;
use App\Models\Tenant\Back\BatchLog;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

class MakePermission extends Command
{
    use UtalityTraits;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tenants:make-permissions-all';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '全テナントに対して、ENUM（列挙型）を用いて権限（Permission）を作成します。';

    /**
     * {@inheritdoc}
     */
    public function handle()
    {
        $tenants = Tenant::all(['id', 'domain', 'database']);

        $bar = $this->output->createProgressBar(count($tenants));
        $bar->start();

        foreach ($tenants as $tenant) {
            try {
                $this->configureTenant($tenant->database);

                // Your command logic here
                $this->info("\nProcessing tenant: {$tenant->database}");
                DB::beginTransaction();
                $log = new BatchLog;
                $log->data_id = $tenant->id;
                $log->log_type = 'TENANT_PROCESS';
                $log->message = "Permissions Creations for {$tenant->database}";
                $log->target_table = 'tenant';
                $log->user_id = config('app.system_user_id', 1); // Assuming user ID 1 is the system user
                $log->mark_flag = BatchLog::STATUS_UNMARKED;
                $log->del_flag = BatchLog::STATUS_ACTIVE;
                $log->save();
                DB::commit();
                $this->info("Log entry created for tenant {$tenant->database}");
                // Step 1: Get enum values (excluding ADMIN)
                $enumPermissions = collect(PermissionEnum::cases())
                    ->filter(fn ($p) => $p !== PermissionEnum::ADMIN)
                    ->map(fn ($p) => $p->toString());

                $existingPermissions = Permission::pluck('name');
                // Step 3: Filter missing permissions
                $missingPermissions = $enumPermissions->diff($existingPermissions);
                $this->info('Missing Permissions: '.$missingPermissions->implode(', '));
                // Step 4: Store missing permissions
                $guardsService = app(GuardsService::class);
                foreach ($missingPermissions as $permission) {
                    $input = GuardInput::fromArray(['name' => $permission]);
                    $guardsService->permission_store($input);
                }
                $existingPermissions = Permission::distinct()->pluck('name');
                $this->info('Existing Permissions: '.$existingPermissions->implode(', '));
                // Reset database connection to avoid cross-tenant data leakage
                DB::purge('tenant');
                $bar->advance();
            } catch (Exception $e) {
                DB::rollBack();
                $this->error("\nError processing tenant on make permission {$tenant->database}: ".$e->getMessage());
            }
        }

        $bar->finish();
        $this->info("\nAll tenants processed!");
    }
}
