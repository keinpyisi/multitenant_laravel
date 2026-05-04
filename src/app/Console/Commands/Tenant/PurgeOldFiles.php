<?php

namespace App\Console\Commands\Tenant;

use App\Console\Commands\System\AllTenant;
use App\Enums\DISK;
use App\Models\Base\Tenant;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PurgeOldFiles extends AllTenant
{
    protected $signature =
        'tenants:purge-old-files '.
        self::TENANT_OPTIONS.
        ' : Target storage disk}'.
        ' {--directory=uploads : Tenant-relative base directory}'.
        ' {--keep-months=3 : Months to keep Excel/CSV files}'.
        ' {--dry : Dry run (no delete)}'.
        ' {--preview : Show first 20 actions}';

    protected $description = '直近 **N ヶ月以内** のファイルについては **Excel / CSV ファイルのみを保持し、それ以外は削除** します。
**N ヶ月より前** のファイルについては **Excel / CSV を含むすべてのファイルを削除** します。';

    /** Keep-list extensions (within window only). Older than window → delete anyway. */
    protected array $excelCsvExt = ['csv', 'xls', 'xlsx', 'xlsm', 'xltx', 'xltm'];

    protected function handleTenant(Tenant $tenant): void
    {
        $diskName = DISK::BACKEND->value;
        $directory = trim((string) $this->option('directory'), '/');
        $keepMonths = (int) ($this->option('keep-months') ?? 3);
        $isDry = (bool) $this->option('dry');
        $preview = (bool) $this->option('preview');

        $tenantName = (string) (current_tenant() ?? ($tenant->database ?? 'tenant'));
        $tenantPath = $tenantName.'/'.$directory;

        $storage = $this->resolveDiskOrSkip($diskName);
        if (! $storage) {
            return;
        }

        // Ensure root exists
        try {
            if (! $storage->exists($tenantPath)) {
                $this->warn("No directory found: {$diskName}:{$tenantPath}");

                return;
            }
        } catch (Throwable $e) {
            $this->warn("Skipping: cannot access root on [{$diskName}] ({$e->getMessage()}).");
            log_message('Purge skip: root access failed', [
                'disk' => $diskName,
                'path' => $tenantPath,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        $cutoff = Carbon::now()->subMonthsNoOverflow($keepMonths);
        $this->info(
            "Scanning {$diskName}:{$tenantPath} | keep-months={$keepMonths} | cutoff={$cutoff->toDateTimeString()}",
        );

        // List files
        try {
            $files = collect($storage->allFiles($tenantPath));
        } catch (Throwable $e) {
            $this->warn("Skipping: listing failed on [{$diskName}:{$tenantPath}] ({$e->getMessage()}).");
            log_message('Purge skip: list failed', ['disk' => $diskName, 'path' => $tenantPath, 'error' => $e->getMessage()]);

            return;
        }

        if ($files->isEmpty()) {
            $this->line("No files under {$tenantPath}");

            return;
        }

        $actions = collect(); // rows: path,last,ext,keep,reason

        foreach ($files as $path) {
            try {
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                $last = Carbon::createFromTimestamp($storage->lastModified($path));
            } catch (Throwable $e) {
                // If metadata fails, treat as very old → delete
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                $last = Carbon::createFromTimestamp(0);
            }

            $olderThanCutoff = $last->lt($cutoff);
            $isExcelCsv = in_array($ext, $this->excelCsvExt, true);

            // Decision:
            // 1) If older than cutoff → DELETE (even if Excel/CSV)
            // 2) Else (within window) → KEEP only if Excel/CSV; otherwise DELETE
            $shouldDelete = $olderThanCutoff || ! $isExcelCsv;

            $actions->push([
                'path' => $path,
                'last' => $last->toDateTimeString(),
                'ext' => $ext,
                'keep' => ! $shouldDelete,
                'reason' => $olderThanCutoff ? 'older-than-cutoff' : ($isExcelCsv ? 'keep-excel-csv' : 'non-excel-csv'),
            ]);
        }

        // Preview
        if ($preview) {
            $this->info("Preview — {$diskName}:{$tenantPath}");
            $this->table(
                ['Action', 'Reason', 'Last Modified', 'Path'],
                $actions
                    ->take(20)
                    ->map(fn ($a) => [$a['keep'] ? 'KEEP' : 'DELETE', $a['reason'], $a['last'], $a['path']])
                    ->toArray(),
            );
            if ($actions->count() > 20) {
                $this->line('... more omitted');
            }
        }

        $toDelete = $actions->where('keep', false)->values();
        $this->line(
            sprintf(
                'Total: %d | Keep: %d | Delete: %d%s',
                $actions->count(),
                $actions->where('keep', true)->count(),
                $toDelete->count(),
                $isDry ? ' [DRY RUN]' : '',
            ),
        );

        if ($toDelete->isEmpty() || $isDry) {
            if ($isDry) {
                $this->comment('[DRY RUN] No files actually deleted.');
            }
            log_message('Tenant purge summary', [
                'tenant' => $tenantName,
                'disk' => $diskName,
                'total' => $actions->count(),
                'keep' => $actions->where('keep', true)->count(),
                'delete' => $toDelete->count(),
                'dry' => $isDry,
                'cutoff' => $cutoff->toDateTimeString(),
            ]);

            return;
        }

        // Delete in chunks and log each path
        $deletedCount = 0;
        foreach ($toDelete->chunk(500) as $chunk) {
            $paths = $chunk->pluck('path')->all();
            try {
                $storage->delete($paths);
                $this->logDeletedFiles($diskName, $tenantName, $paths);
                $deletedCount += count($paths);
            } catch (Throwable $e) {
                log_message('Partial delete failure', [
                    'disk' => $diskName,
                    'tenant' => $tenantName,
                    'error' => $e->getMessage(),
                ]);
                // Fallback per-file
                foreach ($paths as $p) {
                    try {
                        $storage->delete($p);
                        $this->logDeletedFiles($diskName, $tenantName, [$p]);
                        $deletedCount++;
                    } catch (Throwable $inner) {
                        log_message('Failed to delete single file', [
                            'disk' => $diskName,
                            'tenant' => $tenantName,
                            'path' => $p,
                            'error' => $inner->getMessage(),
                        ]);
                    }
                }
            }
        }

        $this->info(" Deleted {$deletedCount} files.");
        log_message('Tenant purge summary', [
            'tenant' => $tenantName,
            'disk' => $diskName,
            'total' => $actions->count(),
            'keep' => $actions->where('keep', true)->count(),
            'delete' => $toDelete->count(),
            'cutoff' => $cutoff->toDateTimeString(),
        ]);
    }

    /** Per-file logging */
    private function logDeletedFiles(string $disk, string $tenant, array $paths): void
    {
        $now = now()->toDateTimeString();
        foreach ($paths as $p) {
            log_message('File deleted', [
                'tenant' => $tenant,
                'disk' => $disk,
                'path' => $p,
                'deleted_at' => $now,
            ]);
        }
    }

    /** Resolve Storage disk or skip gracefully if unconfigured */
    private function resolveDiskOrSkip(string $disk): ?Filesystem
    {
        try {
            return Storage::disk($disk);
        } catch (Throwable $e) {
            $this->warn("Skipping: disk [{$disk}] cannot be initialized ({$e->getMessage()}).");
            log_message('Purge skip: disk init failed', ['disk' => $disk, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
