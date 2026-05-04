<?php

namespace App\Console\Commands\Tenant;

use App\Enums\Role as RoleEnum;
use App\Http\Inputs\GuardInput;
use App\Http\Services\Tenant\Back\Json\GuardsService;
use App\Http\Traits\UtalityTraits;
use App\Models\Base\Tenant;
use App\Models\Tenant\Back\BatchLog;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class MakeRole extends Command
{
    use UtalityTraits;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tenants:make-roles-all';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '全テナントに対して、ENUM（列挙型）を用いてロール（Role）を作成します。';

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
                $log->message = "Roles Creations for {$tenant->database}";
                $log->target_table = 'tenant';
                $log->user_id = 1; // Assuming user ID 1 is the system user
                $log->mark_flag = BatchLog::STATUS_UNMARKED;
                $log->del_flag = BatchLog::STATUS_ACTIVE;
                $log->save();
                DB::commit();
                $this->info("Log entry created for tenant {$tenant->database}");
                // Step 1: Get enum values (excluding ADMIN)
                $enumRoles = collect(RoleEnum::cases())->map(fn ($p) => $p->toString());

                $existingRoles = Role::pluck('name');
                // Step 3: Filter missing permissions
                $missingRoles = $enumRoles->diff($existingRoles);
                $this->info('Missing Roles: '.$missingRoles->implode(', '));
                $guardsService = app(GuardsService::class);
                foreach ($missingRoles as $role) {
                    $input = GuardInput::fromArray(['name' => $role]);
                    $guardsService->store($input);
                }
                $existingRoles = Role::distinct()->pluck('name');
                $this->info('Existing Roles: '.$existingRoles->implode(', '));
                // Reset database connection to avoid cross-tenant data leakage
                DB::purge('tenant');
                $bar->advance();
            } catch (Exception $e) {
                DB::rollBack();
                DB::purge('tenant');
                $this->error("\nError processing tenant on make role {$tenant->database}: ".$e->getMessage());

                continue; // Skip progress bar advance
            }
        }
        // Reset database connection to avoid cross-tenant data leakage
        DB::purge('tenant');
        $bar->finish();
        $this->info("\nAll tenants processed!");
    }
}
