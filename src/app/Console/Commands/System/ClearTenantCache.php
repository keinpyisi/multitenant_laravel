<?php

namespace App\Console\Commands\System;

use App\Enums\DISK;
use App\Enums\TenantContextKey;
use App\Http\Facades\TenantContext;
use App\Models\Base\Tenant;
use App\Support\CategoryCache;
use App\Support\ThemeCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ClearTenantCache extends Command
{
    /**
     * Signature
     *
     * Usage:
     *  php artisan tenants:clear-cache               → clears all tenants
     *  php artisan tenants:clear-cache --tenant=fuji → clears only fuji tenant
     */
    protected $signature = 'tenants:clear-cache {--tenant= : Clear cache for a specific tenant}';

    protected $description = '各テナントのキャッシュファイル（storage/tenants/{tenant}/cache）をすべて削除します。';

    public function handle(): void
    {
        $targetTenant = $this->option('tenant');

        $this->info('Starting tenant cache cleanup...');
        Log::info('Tenant cache cleanup started', ['target' => $targetTenant ?: 'ALL']);

        $query = Tenant::query();
        if ($targetTenant) {
            $query->where('client_name', $targetTenant);
        }

        $tenants = $query->get();
        $disk = Storage::disk(DISK::BACKEND->value);

        if ($tenants->isEmpty()) {
            $this->warn('No tenants found to clear cache for.');

            return;
        }

        foreach ($tenants as $tenant) {
            $tenantSlug = $tenant->client_name;
            $basePath = $tenantSlug.'/';
            $cacheDir = $basePath.'cache';
            $this->clearRedisByTenant($tenantSlug);

            // Set Tenant Context for proper cache prefixing
            TenantContext::set(TenantContextKey::TENANT_NAME->value, $tenantSlug);

            try {
                if ($disk->exists($cacheDir)) {
                    $disk->deleteDirectory($cacheDir);
                    $disk->makeDirectory($cacheDir); // recreate empty cache folder

                    // Force Category Cache version bump
                    CategoryCache::bump();
                    ThemeCache::bump();

                    $this->info("✔ Cleared cache for tenant: {$tenantSlug}");
                    Log::info('Cleared tenant cache', ['tenant' => $tenantSlug]);
                } else {
                    $this->comment("No cache directory found for tenant: {$tenantSlug}");
                }
            } catch (Throwable $e) {
                $this->warn("Standard delete failed: {$e->getMessage()}. Attempting force delete...");

                // Fallback: Shell command force delete
                // We construct the absolute path based on the structure we see in logs
                $fullCachePath = storage_path("tenants/{$tenantSlug}/cache");

                if (is_dir($fullCachePath)) {
                    $cmd = 'rm -rf '.escapeshellarg($fullCachePath);
                    exec($cmd, $out, $ret);

                    if ($ret === 0) {
                        $this->info("✔ Force cleared cache via shell: {$fullCachePath}");
                        // Recreate empty directory so Laravel doesn't complain later
                        if (! is_dir($fullCachePath)) {
                            mkdir($fullCachePath, 0775, true);
                        }
                    } else {
                        $this->error("Force delete also failed. Return code: {$ret}");
                    }
                }
            }

            // Final check for remaining files
            $fullCachePath = storage_path("tenants/{$tenantSlug}/cache");
            if (is_dir($fullCachePath)) {
                $files = glob($fullCachePath.'/*');
                $count = $files ? count($files) : 0;
                if ($count > 0) {
                    $this->error("WARNING: {$count} files remaining in cache directory: {$fullCachePath}");
                    Log::warning('Tenant cache clear incomplete', ['tenant' => $tenantSlug, 'remaining_files' => $count]);
                }
            }
        }

        // Use Laravel's Redis Facade to ensure we use the EXACT same connection as the app
        try {
            $redis = Redis::connection('default');
            $client = $redis->client(); // Phpredis client

            // Debug connection details
            $host = config('database.redis.default.host');
            $port = config('database.redis.default.port');
            $this->info("Targeting Redis via Laravel Config - Host: {$host}, Port: {$port}");
            Log::info("Targeting Redis via Laravel Config - Host: {$host}, Port: {$port}");

            // Execute FLUSHALL
            $redis->command('flushall');

            $this->info('✔ System Redis FLUSHALL executed via Facade.');
            Log::info('✔ System Redis FLUSHALL executed via Facade.');

            // Verify
            $dbsize = $redis->command('dbsize');
            if ($dbsize === 0) {
                $this->info('✔ Verification successful: Redis DBSIZE is 0.');
                Log::info('✔ Verification successful: Redis DBSIZE is 0.');
            } else {
                $this->error("⚠ Verification WARNING: Redis DBSIZE is still {$dbsize} after flush!");
                Log::warning("⚠ Verification WARNING: Redis DBSIZE is still {$dbsize} after flush!");
            }
        } catch (Throwable $e) {
            $this->error('Redis Facade Flush Failed: '.$e->getMessage());
            Log::error('Redis Facade Flush Failed', ['error' => $e->getMessage()]);

            // Fallback to previous Shell attempt if Facade fails hard
            $this->warn('Attempting shell fallback...');

            $cmd = 'if command -v redis-cli >/dev/null 2>&1; then redis-cli FLUSHALL; elif command -v redis6-cli >/dev/null 2>&1; then redis6-cli FLUSHALL; fi';
            exec($cmd, $out, $ret);

            if ($ret === 0) {
                $this->info('✔ Force cleared Redis via shell.');
                Log::info('✔ Force cleared Redis via shell.');
            } else {
                $this->error("Force Redis clear also failed. Return code: {$ret}");
                Log::error('Force Redis clear shell failed', ['return_code' => $ret]);
            }
        }

        $this->info('Tenant cache cleanup completed.');
        Log::info('Tenant cache cleanup completed');
    }

    protected function clearRedisByTenant(string $tenant): void
    {
        $prefix = config('cache.prefix').":tenant:{$tenant}:";

        $redis = Redis::connection();
        $cursor = '0';

        do {
            [$cursor, $keys] = $redis->scan($cursor, 'MATCH', "{$prefix}*", 'COUNT', 1000);

            if (! empty($keys)) {
                $redis->del($keys);
            }
        } while ($cursor !== '0');
    }
}
