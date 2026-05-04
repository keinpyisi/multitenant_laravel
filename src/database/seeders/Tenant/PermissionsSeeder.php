<?php

namespace Database\Seeders\Tenant;

use App\Enums\Permission;
use App\Http\Inputs\GuardInput;
use App\Http\Services\Tenant\Back\Json\GuardsService;
use App\Http\Traits\DBTraits;
use App\Models\Base\Tenant;
use Exception;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PermissionsSeeder extends Seeder
{
    use DBTraits;

    protected GuardsService $guardsService;

    public static ?string $targetTenantName = null;

    public function __construct(GuardsService $guardsService)
    {
        $this->guardsService = $guardsService;
    }

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        try {
            $this->changeDB('common');

            $query = Tenant::query();
            if (self::$targetTenantName) {
                $query->where('client_name', self::$targetTenantName);
            }
            $tenants = $query->get();

            DB::beginTransaction();
            foreach ($tenants as $tenant) {
                $this->createPermissionsForTenant($tenant);
            }
            DB::commit();
        } catch (Exception $ex) {
            log_message('Error occurred during permission seeding: ', [
                'exception' => $ex->getMessage(),
            ]);
            DB::rollBack();
        } finally {
            $this->changeDB('common');
        }
    }

    public function createPermissionsForTenant(Tenant $tenant)
    {
        $this->changeDB($tenant->database);
        foreach (Permission::cases() as $permission) {
            // スーパー管理者権限与える
            $guardInput = GuardInput::fromArray([
                'name' => $permission->value,
            ]);
            $permissions = $this->guardsService->permission_store($guardInput);
        }
    }
}
