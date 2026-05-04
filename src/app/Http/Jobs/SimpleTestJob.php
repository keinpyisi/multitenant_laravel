<?php

namespace App\Http\Jobs;

use App\Http\Jobs\System\TenantJob;
use Exception;
use Illuminate\Support\Facades\Log;

/**
 * A simple tenant-aware job for testing or batch user data processing.
 *
 * @example
 * $jobs[] = new SimpleTestJob(1, ['DATA' => 'ARRAY']);
 * $batch = $this->job_dispatch($jobs, 'User Data Processing Batch');
 * Log::info($batch->id);
 */
class SimpleTestJob extends TenantJob
{
    /**
     * @var int User ID for whom the job is being processed
     */
    protected int $userId;

    /**
     * @var array Data payload to be processed
     */
    protected array $data;

    /**
     * Create a new job instance.
     *
     * @param  int  $userId  User ID
     * @param  array  $data  Data to process
     */
    public function __construct($userId, $data)
    {
        // バッチジョブの使い方
        // $jobs[] = new SimpleTestJob(1, ['DATA' => 'ARRAY']);
        // $batch = $this->job_dispatch($jobs, 'User Data Processing Batch');
        // Log::info($batch->id);

        // Always call parent constructor first to set up tenant context
        parent::__construct();

        $this->userId = $userId;
        $this->data = $data;
    }

    /**
     * {@inheritdoc}
     *
     * Main execution logic for the job.
     *
     * @return void
     *
     * @throws Exception
     */
    public function execute()
    {
        try {
            // Check if tenant is available
            if (! app()->has('tenant')) {
                Log::error('Tenant not available in job execution');

                return;
            }

            // Access tenant context
            $tenant = app('tenant');

            Log::info("Processing data for user {$this->userId} in tenant {$tenant->domain}", [
                'tenant_id' => $this->tenantId,
                'data_size' => count($this->data),
            ]);
            log_message("Processing data for user {$this->userId} in tenant {$tenant->domain}", [
                'tenant_id' => $this->tenantId,
                'data_size' => count($this->data),
            ]);

            // Your job logic here
            // For example:
            foreach ($this->data as $item) {
                // Process each item
                Log::info('Processing item', ['item' => $item]);
                log_message('Processing item', ['item' => $item]);
            }

            Log::info("Completed processing for user {$this->userId}");
            log_message("Completed processing for user {$this->userId}");
        } catch (Exception $e) {
            Log::error('Error in SimpleTestJob', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }
}
