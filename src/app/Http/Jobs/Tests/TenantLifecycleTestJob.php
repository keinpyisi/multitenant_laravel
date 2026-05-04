<?php

namespace App\Http\Jobs\Tests;

use App\Http\Jobs\System\TenantBaseJob;
use Illuminate\Support\Facades\Log;

class TenantLifecycleTestJob extends TenantBaseJob
{
    protected function run(): void
    {
        // Simulate start
        Log::channel('tenant')->info(' TenantLifecycleTestJob started', [
            'tenant' => $this->tenant,
            'time' => now()->toDateTimeString(),
            'connection' => config('queue.default'),
        ]);

        log_message(' TenantLifecycleTestJob started (custom helper)', [
            'tenant' => $this->tenant,
            'time' => now()->toDateTimeString(),
        ]);

        // ───────────────────────────────────────────────
        // Force an intentional failure to trigger JobExceptionOccurred, JobFailed, etc.
        // ───────────────────────────────────────────────
        throw new \RuntimeException(' Simulated failure to trigger queue lifecycle events.');
    }
}
