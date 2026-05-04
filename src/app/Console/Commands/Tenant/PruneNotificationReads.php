<?php

namespace App\Console\Commands\Tenant;

use App\Console\Commands\System\AllTenant;
use App\Models\Base\Tenant;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Prune old rows from tenant_notification_reads (and optionally tenant_notifications) across tenants.
 *
 * Usage examples:
 *  php artisan tenants:prune-notification-reads --days=90
 *  php artisan tenants:prune-notification-reads --tenant=fuji --dry-run --preview
 *  php artisan tenants:prune-notification-reads --days=60 --prune-notifs --notif-days=180
 */
class PruneNotificationReads extends AllTenant
{
    /**
     * Options:
     *   --days         : delete reads older than this many days (default: 90)
     *   --batch        : rows per delete iteration (default: 2000)
     *   --dry-run      : simulate; do not delete
     *   --preview      : print counts before/after
     *   --prune-notifs : also delete old notifications themselves
     *   --notif-days   : delete notifications older than this many days (default: 180)
     *
     * Plus shared options from AllTenant::TENANT_OPTIONS:
     *   --tenant, --only=*, --except=*, --dry-run, --continue-on-error, --no-progress
     */
    protected $signature =
        'tenants:prune-notification-reads '.
        self::TENANT_OPTIONS.
        ' {--days=90 : Delete reads older than this many days}'.
        ' {--batch=2000 : Rows per delete iteration}'.
        ' {--preview : Show BEFORE/AFTER counts}'.
        ' {--prune-notifs : Also prune tenant_notifications}'.
        ' {--notif-days=180 : Delete notifications older than this many days}';

    protected $description = '全テナントの通知既読データ（tenant_notification_reads）を期限で削除し、必要に応じて通知本体も整理します。';

    protected function handleTenant(Tenant $tenant): void
    {
        // AllTenant already configured the default connection for this tenant.
        $conn = DB::getDefaultConnection();
        $isDry = (bool) $this->option('dry-run'); // from shared options
        $batch = (int) $this->option('batch');
        $days = (int) $this->option('days');
        $preview = (bool) $this->option('preview');

        $alsoPruneNotifs = (bool) $this->option('prune-notifs');
        $notifDays = (int) $this->option('notif-days');

        $cutoffReads = now()->subDays($days);
        $cutoffNotifs = now()->subDays($notifDays);

        // Per-tenant contextual logging
        log_message([
            'tenant' => $tenant->database,
            'cmd' => 'tenants:prune-notification-reads',
            'opts' => [
                'days' => $days,
                'batch' => $batch,
                'dry-run' => $isDry,
                'preview' => $preview,
                'prune-notifs' => $alsoPruneNotifs,
                'notif-days' => $notifDays,
            ],
        ]);

        try {
            // BEFORE counts
            $readsCountBefore = DB::connection($conn)
                ->table('tenant_notification_reads')
                ->where('read_at', '<', $cutoffReads)
                ->count();

            $notifsCountBefore = null;
            if ($alsoPruneNotifs) {
                $notifsCountBefore = DB::connection($conn)
                    ->table('tenant_notifications')
                    ->where('created_at', '<', $cutoffNotifs)
                    ->count();
            }

            if ($preview) {
                $this->info("{$tenant->database} — BEFORE");
                $this->table(
                    ['Table', 'OlderThan', 'Candidates'],
                    array_filter([
                        ['tenant_notification_reads', $cutoffReads->toDateTimeString(), (string) $readsCountBefore],
                        $alsoPruneNotifs
                          ? ['tenant_notifications', $cutoffNotifs->toDateTimeString(), (string) $notifsCountBefore]
                          : null,
                    ]),
                );
            }

            if ($isDry) {
                $this->comment('[DRY RUN] Skipping deletes.');

                return;
            }

            // Delete reads in batches
            $deletedReads = 0;
            do {
                $affected = DB::connection($conn)
                    ->table('tenant_notification_reads')
                    ->where('read_at', '<', $cutoffReads)
                    ->orderBy('id')
                    ->limit($batch)
                    ->delete();
                $deletedReads += $affected;
            } while ($affected > 0);

            $this->info("{$tenant->database}: deleted reads = {$deletedReads}");
            log_message('Deleted tenant_notification_reads', [
                'tenant' => $tenant->database,
                'deleted' => $deletedReads,
            ]);

            // Optionally delete old notifications themselves (FK should cascade reads)
            $deletedNotifs = 0;
            if ($alsoPruneNotifs) {
                do {
                    $affected = DB::connection($conn)
                        ->table('tenant_notifications')
                        ->where('created_at', '<', $cutoffNotifs)
                        ->orderBy('id')
                        ->limit($batch)
                        ->delete();
                    $deletedNotifs += $affected;
                } while ($affected > 0);

                $this->info("{$tenant->database}: deleted notifications = {$deletedNotifs}");
                log_message('Deleted tenant_notifications', [
                    'tenant' => $tenant->database,
                    'deleted' => $deletedNotifs,
                ]);
            }

            // AFTER counts (optional)
            if ($preview) {
                $readsCountAfter = DB::connection($conn)
                    ->table('tenant_notification_reads')
                    ->where('read_at', '<', $cutoffReads)
                    ->count();

                $rows = [['tenant_notification_reads', $cutoffReads->toDateTimeString(), (string) $readsCountAfter]];

                if ($alsoPruneNotifs) {
                    $notifsCountAfter = DB::connection($conn)
                        ->table('tenant_notifications')
                        ->where('created_at', '<', $cutoffNotifs)
                        ->count();
                    $rows[] = ['tenant_notifications', $cutoffNotifs->toDateTimeString(), (string) $notifsCountAfter];
                }

                $this->info("{$tenant->database} — AFTER");
                $this->table(['Table', 'OlderThan', 'Remaining'], $rows);
            }
        } catch (Throwable $e) {
            // Keep going to next tenant; AllTenant will respect --continue-on-error
            log_message('Prune notification reads failed.', [
                'tenant' => $tenant->database,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            $this->error("Failed for tenant {$tenant->database}: {$e->getMessage()}");

            // Re-throw to let AllTenant handle rollback / continue logic
            throw $e;
        }
    }
}
