<?php

namespace App\Http\Jobs;

use App\Http\Jobs\System\TenantBaseJob;

class TenantFailingTestJob extends TenantBaseJob
{
    protected function run(): void
    {
        log_message('Intentional failure for testing', [
            'tenant' => $this->tenant,
            'time' => now()->toDateTimeString(),
        ]);
        throw new \RuntimeException('Intentional failure for testing');
    }
}
