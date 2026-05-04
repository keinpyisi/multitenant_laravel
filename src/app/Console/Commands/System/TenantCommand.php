<?php

namespace App\Console\Commands\System;

use App\Http\Traits\UtalityTraits;
use Exception;
use Illuminate\Console\Command;

/**
 * Class TenantCommand
 *
 * Abstract base class for executing tenant-specific Artisan commands.
 * Child commands should extend this class and implement `performCommand()` to define tenant logic.
 *
 * Usage:
 * Extend this class when creating Artisan commands that must act per tenant.
 */
abstract class TenantCommand extends Command
{
    use UtalityTraits;

    /**
     * Execute the command for a specific tenant slug.
     *
     * This method configures the tenant context using the provided slug,
     * and then calls the subclass's `performCommand()` method.
     *
     * @param  string  $tenantSlug  The slug/identifier for the tenant (e.g., 'client_a')
     * @return mixed Return code or data from `performCommand`, or 1 on error
     */
    protected function executeTenantCommand($tenantSlug)
    {
        try {
            $tenant = $this->configureTenant($tenantSlug);
            $this->info("Running command for tenant: {$tenantSlug}");

            return $this->performCommand($tenant);
        } catch (Exception $e) {
            $this->error("Error for tenant {$tenantSlug}: ".$e->getMessage());

            return 1;
        }
    }

    /**
     * Perform the actual command logic for the tenant.
     *
     * This method must be implemented by subclasses to define the operation
     * that should run within the context of a specific tenant.
     *
     * @param  mixed  $tenant  The configured tenant object returned by configureTenant()
     * @return mixed Can return anything (usually an integer status code or void)
     */
    abstract protected function performCommand($tenant);
}
