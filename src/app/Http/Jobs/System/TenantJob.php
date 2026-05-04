<?php

namespace App\Http\Jobs\System;

use App\Enums\DISK;
use App\Enums\TenantContextKey;
use App\Http\Facades\TenantContext;
use App\Http\Traits\DBTraits;
use App\Models\Tenant\Tenant;
use Exception;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\Interruptible;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Abstract base class for tenant-specific queued jobs.
 * Ensures that the tenant context is properly established before execution.
 *
 * Handles:
 * - Setting the PostgreSQL search path
 * - Registering the tenant instance
 * - Configuring tenant-specific logging and authentication
 * - Reconnecting the tenant object if missing
 *
 * Child classes must implement the `execute()` method.
 */
abstract class TenantJob implements ShouldQueue, Interruptible
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    use DBTraits;

    /**
     * @var int|null Tenant ID
     */
    protected $tenantId;

    /**
     * @var string|null Tenant slug (e.g., domain)
     */
    protected $tenantSlug;

    /**
     * @var string|null Tenant database schema name
     */
    protected $tenantDatabase;

    /**
     * @var Tenant|null The tenant model instance
     */
    protected $tenantObject; // Store the tenant object

    /**
     * Constructor that captures tenant context during job dispatch.
     */
    public function __construct()
    {
        // Log::info('TenantJob constructor called', [
        //   'class' => get_called_class(),
        //   'has_tenant' => app()->has('tenant'),
        // ]);

        // Capture tenant information at job creation time
        if (app()->has('tenant')) {
            $tenant = app('tenant');
            $this->tenantId = $tenant->id;
            $this->tenantSlug = config('queue.tenant_slug') ?? $tenant->domain;
            $this->tenantDatabase = $tenant->database;
            TenantContext::set(TenantContextKey::TENANT_NAME->value, $this->tenantSlug);
            TenantContext::set(TenantContextKey::TENANT_ID->value, $this->tenantId);
            // Store the tenant object itself
            $this->tenantObject = $tenant;

            //   Log::info('Tenant info captured', [
            //     'tenant_id' => $this->tenantId,
            //     'tenant_slug' => $this->tenantSlug,
            //     'tenant_database' => $this->tenantDatabase,
            //   ]);
        }
    }

    /**
     * Laravel queue job handler.
     * Sets up tenant environment, executes the job, and disconnects DB.
     *
     * @throws Exception
     */
    public function handle()
    {
        // Log::info('TenantJob handle method called', [
        //   'class' => get_called_class(),
        //   'tenant_id' => $this->tenantId ?? 'not set',
        // ]);

        try {
            // Set up tenant context before job execution
            $this->setupTenantContext();

            // Call the actual job implementation
            // Log::info('About to execute job');
            $this->execute();
            // Log::info('Job execution completed');
        } catch (Exception $e) {
            //   Log::error('Error in job execution', [
            //     'exception' => $e->getMessage(),
            //     'trace' => $e->getTraceAsString(),
            //   ]);
            throw $e;
        } finally {
            // Always disconnect from DB to prevent leaking connections
            DB::disconnect();
        }
    }

    /**
     * Sets up database search path and application config for the tenant.
     *
     * @throws Exception
     */
    protected function setupTenantContext()
    {
        // Log::info('Setting up tenant context', [
        //   'tenant_id' => $this->tenantId ?? 'not set',
        //   'tenant_database' => $this->tenantDatabase ?? 'not set',
        // ]);

        if ($this->tenantId && $this->tenantDatabase) {
            try {
                $this->changeDB($this->tenantDatabase);
                //  Log::info("Search path set to {$this->tenantDatabase}");

                $this->configureTenantSettings();

                // Register the tenant instance in the container
                if ($this->tenantObject) {
                    // Use the stored tenant object
                    app()->instance('tenant', $this->tenantObject);
                    //    Log::info('Tenant instance registered from stored object');
                } else {
                    // Recreate tenant instance if needed
                    //  Log::info('Recreating tenant instance from database');
                    $tenant = Tenant::find($this->tenantId);
                    if ($tenant) {
                        app()->instance('tenant', $tenant);
                        $this->tenantObject = $tenant;
                        // Log::info('Tenant instance recreated successfully');
                    } else {
                        // Log::warning("Could not find tenant with ID {$this->tenantId}");
                    }
                }
            } catch (Exception $e) {
                // Log::error('Error setting up tenant context', [
                //   'exception' => $e->getMessage(),
                //   'trace' => $e->getTraceAsString(),
                // ]);
                throw $e;
            }
        } else {
            //   Log::warning('Missing tenant information, cannot set up context', [
            //     'tenant_id' => $this->tenantId ?? 'not set',
            //     'tenant_database' => $this->tenantDatabase ?? 'not set',
            //   ]);
        }
    }

    /**
     * Configure application settings and logging for the current tenant.
     * Also ensures tenant log directory is created.
     */
    protected function configureTenantSettings()
    {
        // Ensure the tenant log directory exists
        $disk = Storage::disk(DISK::LOG->value);

        // Relative path inside 'tenant' disk
        $relativeLogFolder = "{$this->tenantSlug}/logs";

        // Ensure log directory exists
        if (! $disk->exists($relativeLogFolder)) {
            $disk->makeDirectory($relativeLogFolder);
        }

        $logPath = $disk->path("{$this->tenantSlug}/logs/laravel.log");

        // Configure tenant-specific settings
        config([
            'database.connections.tenant.search_path' => $this->tenantDatabase,
            'auth.guards.tenant.provider' => 'tenants',
            'logging.channels.tenant' => [
                'driver' => 'daily',
                'path' => $logPath,
                'level' => 'debug',
                'days' => 14,
            ],
            'queue.tenant_id' => $this->tenantId,
            'queue.tenant_slug' => $this->tenantSlug,
        ]);
        // Re-configure the logging system to recognize the new channel
        app('log')->forgetChannel('tenant');
    }

    /**
     * This method must be implemented by any job extending this base class.
     * It defines the core task logic.
     *
     * @return void
     */
    abstract public function execute();

    /**
     * Handle worker signals (SIGTERM) by running the job's logic synchronously.
     */
    public function interrupted(int $signal): void
    {
        Log::warning('Job interrupted, running handle not as a job', [
            'job' => static::class,
            'signal' => $signal,
            'tenant' => $this->tenantSlug ?? null,
        ]);

        $this->handle();
    }

    public function failed(\Throwable $exception)
    {
        Log::error('TenantJob failed', [
            'job_class' => static::class,
            'exception' => $exception->getMessage(),
            'trace' => $exception->getTraceAsString(),
            'tenant_id' => $this->tenantId ?? null,
            'tenant_slug' => $this->tenantSlug ?? null,
        ]);
    }
}
