<?php

namespace App\Http\Support;

use App\Enums\DISK;
use App\Enums\TenantContextKey;
use App\Http\Facades\TenantContext;
use App\Http\Traits\DBTraits;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

class TenantRuntimeBootstrapper
{
    use DBTraits;

    public static function boot(
        string $tenantSlug,
        ?int $tenantId = null,
        ?string $schema = null,
        ?array $payload = null,
    ): void {
        TenantContext::set(TenantContextKey::TENANT_NAME->value, $tenantSlug);
        if ($tenantId !== null) {
            TenantContext::set(TenantContextKey::TENANT_ID->value, $tenantId);
        }

        // Ensure DB/search_path is switched for this tenant before job queries run.
        $targetSchema = $schema ?: $tenantSlug;
        (new self)->changeDB($targetSchema);

        // -----------------------------
        // ✅ (A) tenant logging dynamic
        // -----------------------------
        $logDisk = Storage::disk(DISK::LOG->value);
        $logDir = "{$tenantSlug}/logs";
        if (! $logDisk->exists($logDir)) {
            $logDisk->makeDirectory($logDir);
        }
        $logPath = $logDisk->path("{$logDir}/laravel.log");

        // Daily rotation; keep only N days. Use 'info' when not debugging to reduce log size.
        Config::set('logging.channels.tenant', [
            'driver' => 'daily',
            'path' => $logPath,
            'level' => config('app.debug') ? 'debug' : 'info',
            'days' => config('logging.tenant_days', 7),
        ]);
    }
}
