<?php

namespace App\Http\Jobs;

use App\Http\Jobs\System\TenantBaseJob;
use Illuminate\Support\Facades\Log;

class TenantTestQueueJob extends TenantBaseJob
{
    protected function run(): void
    {
        Log::channel('tenant')->info(' TenantTestQueueJob executed', [
            'tenant' => $this->tenant,
            'time' => now()->toDateTimeString(),
            'connection' => config('queue.default'),
        ]);

        log_message(' TenantTestQueueJob executed (custom helper)', [
            'tenant' => $this->tenant,
            'time' => now()->toDateTimeString(),
        ]);
    }
}
