<?php

namespace App\Console\Commands\Tenant;

use App\Http\Traits\UtalityTraits;
use App\Models\Base\Tenant;
use App\Models\Tenant\Back\BatchLog;
use App\Models\Tenant\Back\ProductMainCategory;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RenamePermission extends Command
{
    use UtalityTraits;

    protected $signature = 'tenants:rename-permissions';

    protected $description = '全テナントの権限名をリネームします。';

    /** @var array<string,string> old_name => new_name */
    /** @var array<string,string> old_name => new_name */
    protected $renameMap = [
        // ===== 定番商品発注 =====
        '(統計カード)担当店舗が発注した数' => '(統計カード)【定番商品発注】今月の発注件数',

        '(統計カード)定番商品店長未処理件数' => '(統計カード)【定番商品発注】店長承認まち件数',

        '(統計カード)定番商品本部未処理件数' => '(統計カード)【定番商品発注】本部承認まち件数',

        '(統計カード)定番商品業者未処理件数' => '(統計カード)【定番商品発注】業者承認まち件数',

        '(統計カード)定番商品出荷未処理件数' => '(統計カード)【定番商品発注】出荷まち件数',

        '(統計カード)未確認の却下注文' => '(統計カード)【定番商品発注】未確認の却下件数',

        // ===== 販促物作成依頼 =====
        '(統計カード)販促物店長未処理件数' => '(統計カード)【販促物作成依頼】店長承認まち件数',

        '(統計カード)販促物本部未処理件数' => '(統計カード)【販促物作成依頼】本部承認まち件数',

        '(統計カード)販促物業者未処理件数' => '(統計カード)【販促物作成依頼】業者承認まち件数',

        '(統計カード)販促物出荷未処理件数' => '(統計カード)【販促物作成依頼】出荷まち件数',

        '(統計カード)販促物未確認の却下注文' => '(統計カード)【販促物作成依頼】未確認の却下件数',

        '(統計カード)販促物担当部門が依頼した今月の件数' => '(統計カード)【販促物作成依頼】今月の依頼件数',
    ];

    public function handle()
    {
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
                $log->message = "Renaming permissions for {$tenant->database}";
                $log->target_table = 'tenant';
                $log->user_id = config('app.system_user_id', 1);
                $log->mark_flag = BatchLog::STATUS_UNMARKED;
                $log->del_flag = BatchLog::STATUS_ACTIVE;
                $log->save();

                // ---- リネーム ----
                // ---- Rename (Permission + Role) ----
                foreach ($this->renameMap as $old => $new) {
                    // ========== Permission ==========
                    $permission = Permission::where('name', $old)->first();
                    if ($permission) {
                        $exists = Permission::where('name', $new)->exists();
                        if ($exists) {
                            $this->warn("Skip permission: '{$new}' already exists.");
                        } else {
                            $permission->name = $new;
                            $permission->save();
                            $this->info("Permission renamed: '{$old}' → '{$new}'");
                        }
                    } else {
                        $this->warn("Permission not found: {$old}");
                    }

                    // ========== Role ==========
                    $role = Role::where('name', $old)->first();
                    if ($role) {
                        $existsRole = Role::where('name', $new)->exists();
                        if ($existsRole) {
                            $this->warn("Skip role: '{$new}' already exists.");
                        } else {
                            $role->name = $new;
                            $role->save();
                            $this->info("Role renamed: '{$old}' → '{$new}'");
                        }
                    } else {
                        // Not always present; depends on your history
                        $this->line("Role not found (ok): {$old}");
                    }
                }

                // ---- Main Category Stat Card rename (pattern-based) ----
                $cats = ProductMainCategory::query()->get(['id', 'name', 'type']);

                foreach ($cats as $cat) {
                    $catName = trim((string) ($cat->name ?? ''));
                    if ($catName === '') {
                        continue;
                    }

                    // prefix by type
                    $prefix = match ($cat->type) {
                        'product' => '【定番商品発注】',
                        'dynamic_form' => '【販促物作成依頼】',
                        default => null, // unknown type -> skip safely
                    };

                    if (! $prefix) {
                        $this->warn("Skip category (unknown type): id={$cat->id}, type={$cat->type}");

                        continue;
                    }

                    $old = '(統計カード)'.$catName.' 今月の発注金額';
                    $new = '(統計カード)'.$prefix.'今月の発注金額('.$catName.')';

                    // ========== Permission rename ==========
                    $perm = Permission::where('name', $old)->first();
                    if ($perm) {
                        if (! Permission::where('name', $new)->exists()) {
                            $perm->name = $new;
                            $perm->save();
                            $this->info("MainCat Permission renamed: '{$old}' → '{$new}'");
                        } else {
                            $this->warn("MainCat Permission skip: '{$new}' already exists.");
                        }
                    } else {
                        $this->line("MainCat Permission not found (ok): {$old}");
                    }

                    // ========== Role rename ==========
                    $role = Role::where('name', $old)->first();
                    if ($role) {
                        if (! Role::where('name', $new)->exists()) {
                            $role->name = $new;
                            $role->save();
                            $this->info("MainCat Role renamed: '{$old}' → '{$new}'");
                        } else {
                            $this->warn("MainCat Role skip: '{$new}' already exists.");
                        }
                    } else {
                        $this->line("MainCat Role not found (ok): {$old}");
                    }
                }

                // clear spatie cache per tenant
                app(PermissionRegistrar::class)->forgetCachedPermissions();
                DB::commit();
                DB::purge('tenant');

                $bar->advance();
            } catch (Exception $e) {
                DB::rollBack();
                $this->error("\nError: {$tenant->database}: ".$e->getMessage());
            }
        }

        $bar->finish();
        $this->info("\nAll tenants processed!");
    }
}
