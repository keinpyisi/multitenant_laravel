<?php

namespace App\Console\Commands\Tenant;

use App\Http\Inputs\GuardInput;
use App\Http\Services\Tenant\Back\Json\GuardsService;
use App\Http\Traits\UtalityTraits;
use App\Models\Base\Tenant;
use App\Models\Tenant\Back\BatchLog;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

class DestroyPermission extends Command
{
    use UtalityTraits;

    protected $signature = 'tenants:destroy-permissions';

    protected $description = '全テナントから権限を削除します。';

    public function handle()
    {
        $permissionsToDelete = [
            '(販促物作成依頼)業者承認',
            '(販促物作成依頼)完了処理',
            '(販促物作成依頼)中止処理',
            '(定番商品発注)中止処理_発注者用',
            '(定番商品発注)中止処理_管理者用',
        ];

        $tenants = Tenant::all(['id', 'database']);
        $bar = $this->output->createProgressBar($tenants->count());
        $bar->start();

        foreach ($tenants as $tenant) {
            try {
                $this->configureTenant($tenant->database);
                $this->info("\nProcessing tenant: {$tenant->database}");

                DB::beginTransaction();

                // Log
                $log = new BatchLog;
                $log->data_id = $tenant->id;
                $log->log_type = 'TENANT_PROCESS';
                $log->message = "Deleting promo permissions for {$tenant->database}";
                $log->target_table = 'tenant';
                $log->user_id = config('app.system_user_id', 1);
                $log->mark_flag = BatchLog::STATUS_UNMARKED;
                $log->del_flag = BatchLog::STATUS_ACTIVE;
                $log->save();

                $guardsService = app(GuardsService::class);

                foreach ($permissionsToDelete as $pName) {
                    // Find permission by name
                    $permission = Permission::where('name', $pName)->first();

                    if (! $permission) {
                        $this->warn("Permission not found: {$pName}");

                        continue;
                    }

                    $permissionId = $permission->id;

                    // Build input for destroy
                    $input = GuardInput::fromArray(['name' => $pName]);

                    // Call destroy with ID + tenant name
                    $guardsService->permission_destroy($input, $tenant->database, $permissionId);

                    $this->info("Deleted: {$pName} (ID: {$permissionId})");
                }

                DB::commit();
                DB::purge('tenant');

                $bar->advance();
            } catch (Exception $e) {
                DB::rollBack();
                $this->error("\nError deleting {$tenant->database}: ".$e->getMessage());
            }
        }

        $bar->finish();
        $this->info("\nAll tenants processed!");
    }
}
