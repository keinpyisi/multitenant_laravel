<?php

// app/Console/Commands/Tenant/EnsureRolesPermissionsTenant.php

namespace App\Console\Commands\Tenant;

use App\Console\Commands\System\TenantCommand;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Tenant\Back\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

class EnsureRolesPermissionsTenant extends TenantCommand
{
    protected $signature =
        'tenants:ensure-roles-permissions {tenant : The tenant slug}'.
        ' {--dry : Show what would be added; make no changes}'.
        ' {--preview : Print summaries (roles/permissions/assignments)}';

    protected $description = '特定のテナントに対してロールと権限を（追加のみで）確実に作成し、ユーザー #1 / #2 のポリシーを適用します。';

    public function handle(): int
    {
        $tenantSlug = (string) $this->argument('tenant');

        return (int) $this->executeTenantCommand($tenantSlug);
    }

    protected function guards(): array
    {
        // Adjust to your app
        return ['sanctum', 'tenants'];
    }

    protected function rolePermissionMap(): array
    {
        $all = array_map(fn ($p) => $p->value, Permission::cases());
        $viewDefaults = array_map(fn ($p) => $p->value, Permission::defaultViewPermissions());

        return [
            Role::ADMIN->value => $all,
        ];
    }

    protected function allPermissionNames(): array
    {
        return array_map(fn ($p) => $p->value, Permission::cases());
    }

    protected function allRoleNames(): array
    {
        return array_map(fn ($r) => $r->value, Role::cases());
    }

    /**
     * Runs within the configured tenant context (called by executeTenantCommand()).
     */
    protected function performCommand($tenant): int
    {
        $dry = (bool) $this->option('dry');
        $preview = (bool) $this->option('preview');
        $conn = DB::getDefaultConnection();

        $this->info("Ensuring roles & permissions for tenant: {$tenant->database}");
        if (! $dry) {
            // ---- RESET (clear existing for this guard) ----
            DB::connection($conn)->table('role_has_permissions')->delete();
            DB::connection($conn)->table('model_has_roles')->delete();
            DB::connection($conn)->table('model_has_permissions')->delete();
            DB::connection($conn)->table('roles')->delete();
            DB::connection($conn)->table('permissions')->delete();
        }
        try {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $roleMap = $this->rolePermissionMap();
            $allPerms = $this->allPermissionNames();
            $allRoles = $this->allRoleNames();

            foreach ($this->guards() as $guard) {
                $this->info("Guard: {$guard}");

                // 1) Ensure all permissions exist for this guard (add-only)
                $existingPerms = SpatiePermission::on($conn)->where('guard_name', $guard)->pluck('name')->all();

                $missingPerms = array_values(array_diff($allPerms, $existingPerms));
                if ($preview && $missingPerms) {
                    $this->line('Missing permissions: '.implode(', ', $missingPerms));
                }
                if (! $dry) {
                    foreach ($missingPerms as $name) {
                        SpatiePermission::on($conn)->firstOrCreate([
                            'name' => $name,
                            'guard_name' => $guard,
                        ]);
                    }
                }

                // 2) Ensure all roles exist for this guard (add-only)
                $existingRoles = SpatieRole::on($conn)->where('guard_name', $guard)->pluck('name')->all();

                $missingRoles = array_values(array_diff($allRoles, $existingRoles));
                if ($preview && $missingRoles) {
                    $this->line('Missing roles: '.implode(', ', $missingRoles));
                }
                if (! $dry) {
                    foreach ($missingRoles as $name) {
                        SpatieRole::on($conn)->firstOrCreate([
                            'name' => $name,
                            'guard_name' => $guard,
                        ]);
                    }
                }

                // 3) Role -> Permission linking (add-only)
                foreach ($roleMap as $roleName => $permNames) {
                    /** @var SpatieRole|null $role */
                    $role = SpatieRole::on($conn)->where('name', $roleName)->where('guard_name', $guard)->first();

                    if (! $role) {
                        continue;
                    }

                    $roleCurrent = $role->permissions()->pluck('name')->all();
                    $toAdd = array_values(array_diff($permNames, $roleCurrent));
                    if ($toAdd && ! $dry) {
                        // names are OK here since perms for this guard now exist
                        $role->givePermissionTo($toAdd);
                    }
                }

                // 4) Users #1 & #2 (policy-aware audit + add-only)
                $users = User::on($conn)->findMany([1, 2]);

                // Resolve policy targets for this guard
                $adminRole = SpatieRole::on($conn)->where('name', Role::ADMIN->value)->where('guard_name', $guard)->first();
             
                $adminPerm = SpatiePermission::on($conn)
                    ->where('name', Permission::ADMIN->value)
                    ->where('guard_name', $guard)
                    ->first();
                $supplierPerm = SpatiePermission::on($conn)
                    ->where('name', Permission::SUPPLIER->value)
                    ->where('guard_name', $guard)
                    ->first();

                // ---- AUDIT (before writes): show what each user SHOULD have by policy
                $reportRows = [];
                $sampleLimit = 10;

                foreach ($users as $user) {
                    $roleNames = $user->roles()->where('guard_name', $guard)->pluck('name')->all();
                    $permNames = $user->permissions()->where('guard_name', $guard)->pluck('name')->all();

                    $expectedRoles = [];
                    $expectedPerms = [];

                    if ($adminRole) {
                            $expectedRoles[] = $adminRole->name;
                        }
                        if ($adminPerm) {
                            $expectedPerms[] = $adminPerm->name;
                        }

                    $missingRoles = array_values(array_diff($expectedRoles, $roleNames));
                    $missingPerms = array_values(array_diff($expectedPerms, $permNames));
                    $missingSample = array_slice($missingPerms, 0, $sampleLimit);

                    $reportRows[] = [
                        'User ID' => $user->id,
                        'Login ID' => $user->login_id,
                        'Roles (guard)' => $roleNames ? implode(', ', $roleNames) : '—',
                        'Missing Roles' => $missingRoles ? implode(', ', $missingRoles) : '—',
                        'Perms (have)' => number_format(count($permNames)),
                        'Perms (missing)' => number_format(count($missingPerms)),
                        'Missing (sample)' => $missingPerms ? implode(', ', $missingSample) : '—',
                    ];
                }

                $this->table(
                    [
                        'User ID',
                        'Login ID',
                        'Roles (guard)',
                        'Missing Roles',
                        'Perms (have)',
                        'Perms (missing)',
                        'Missing (sample)',
                    ],
                    $reportRows,
                );

                // ---- ENFORCE (add-only) per policy
                foreach ($users as $user) {
                    // User #1: Supplier role + Supplier permission
                    if ((int) $user->id === 1) {
                        if ($supplierRole && ! $user->hasRole($supplierRole)) {
                            if ($dry) {
                                $this->info("[DRY] Would assign role '{$supplierRole->name}' to user #{$user->id} on guard '{$guard}'");
                            } else {
                                $user->assignRole($supplierRole); // pass model for guard-safety
                            }
                        }
                        if ($supplierPerm && ! $user->hasPermissionTo($supplierPerm)) {
                            if ($dry) {
                                $this->info(
                                    "[DRY] Would give permission '{$supplierPerm->name}' to user #{$user->id} on guard '{$guard}'",
                                );
                            } else {
                                $user->givePermissionTo($supplierPerm); // pass model
                            }
                        }
                    }

                    // User #2: Admin role + Admin permission
                    if ((int) $user->id === 2) {
                        if ($adminRole && ! $user->hasRole($adminRole)) {
                            if ($dry) {
                                $this->info("[DRY] Would assign role '{$adminRole->name}' to user #{$user->id} on guard '{$guard}'");
                            } else {
                                $user->assignRole($adminRole); // pass model
                            }
                        }
                        if ($adminPerm && ! $user->hasPermissionTo($adminPerm)) {
                            if ($dry) {
                                $this->info(
                                    "[DRY] Would give permission '{$adminPerm->name}' to user #{$user->id} on guard '{$guard}'",
                                );
                            } else {
                                $user->givePermissionTo($adminPerm); // pass model
                            }
                        }
                    }
                }

                // Optional: additionally guarantee (idempotent) after the loop (redundant but safe)
                // app(PermissionRegistrar::class)->setPermissionsTeamId(null); // if you use teams

                app(PermissionRegistrar::class)->forgetCachedPermissions();
            }

            $this->info("Ensure completed for {$tenant->database}");

            return 0;
        } catch (Throwable $e) {
            $this->error("Failed for tenant {$tenant->database}: {$e->getMessage()}");

            return 1;
        }
    }
}
