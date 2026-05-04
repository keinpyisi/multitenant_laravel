<?php

/**
 * Console Kernel Command Scheduling
 *
 * This file defines all the scheduled Artisan commands for the Laravel application.
 * Commands are scheduled using the `Illuminate\Console\Scheduling\Schedule` class.
 *
 * Scheduled Commands:
 * - `TerminateIdleConnections`: This command runs every minute and terminates
 *   long-idle PostgreSQL connections to prevent resource exhaustion.
 *
 * Scheduling Behavior:
 * - `->everyMinute()`: Ensures frequent cleanup of idle DB connections.
 * - `->withoutOverlapping()`: Prevents overlap if a previous instance is still running.
 *
 * Additional Notes:
 * - Add new scheduled commands in this file using `Schedule::command(...)`.
 * - You can register Closure-based commands using Artisan::command().
 *
 * @see https://laravel.com/docs/scheduling
 */

use App\Console\Commands\System\CompressLogs;
use App\Console\Commands\System\PruneCaches;
use App\Console\Commands\System\PruneLogs;
use App\Console\Commands\System\TerminateIdleConnections;
use App\Console\Commands\Tenant\ResetAllShopBudgets;
use Illuminate\Support\Facades\Schedule;
use Spatie\Health\Commands\RunHealthChecksCommand;
use Spatie\Health\Commands\ScheduleCheckHeartbeatCommand;

$scheduleLogPath = static fn (): string => storage_path('logs/laravel-schedule-'.now()->toDateString().'.log');

Schedule::command(RunHealthChecksCommand::class)
    ->everyMinute()
    ->appendOutputTo($scheduleLogPath());

Schedule::command(ScheduleCheckHeartbeatCommand::class)
    ->everyMinute()
    ->appendOutputTo($scheduleLogPath());

// Compress log files older than 1 day (gzip) so logs don't get too heavy
Schedule::command(CompressLogs::class, ['--days' => 1])
    ->dailyAt('03:30')
    ->timezone('Asia/Tokyo')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Prune daily schedule output logs (keep 7 days by default)
Schedule::command(PruneLogs::class, ['--days' => 7])
    ->dailyAt('03:35')
    ->timezone('Asia/Tokyo')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// ─────────────────────────────────────────────
// Cache cleanup (imports directory, keep 3 months)
// ─────────────────────────────────────────────
// Schedule::command('tenants:clear-cache')
//     ->monthlyOn(1, '00:25')
//     ->timezone('Asia/Tokyo')
//     ->withoutOverlapping()
//     ->onOneServer()
//     ->runInBackground();
// ─────────────────────────────────────────────
// Cache cleanup — daily (default + tenant file cache)
// ─────────────────────────────────────────────
// Schedule::command(PruneCaches::class)
//     ->dailyAt('03:10')
//     ->timezone('Asia/Tokyo')
//     ->withoutOverlapping()
//     ->onOneServer()
//     ->runInBackground();
// ─────────────────────────────────────────────
// Continuous tenant queue supervisor
// Runs every 5 minutes to ensure queue workers
// are started, rotated hourly, and monitored.
// ─────────────────────────────────────────────
// Schedule::command('tenants:queue-supervisor --queue=default --rotate=3600 --refresh=60')
//   ->everyMinute()
//   ->withoutOverlapping()
//   ->onOneServer()
//   ->runInBackground();
// ─────────────────────────────────────────────
// Idle connection terminator — every minute
// ─────────────────────────────────────────────
// Schedule::command(TerminateIdleConnections::class)
//     ->everyMinute()
//     ->withoutOverlapping()
//     ->onOneServer()
//     ->runInBackground();
// ─────────────────────────────────────────────
// Notification read pruning — monthly cleanup
// ─────────────────────────────────────────────
Schedule::command('tenants:prune-notification-reads --prune-notifs --notif-days=180')
    ->monthlyOn(1, '00:10')
    ->timezone('Asia/Tokyo')
    ->withoutOverlapping()
    ->onOneServer()
    ->appendOutputTo($scheduleLogPath())
    ->runInBackground();

// ─────────────────────────────────────────────
// File cleanup (imports directory, keep 3 months)
// ─────────────────────────────────────────────
Schedule::command('tenants:purge-old-files --directory=imports --keep-months=3')
    ->monthlyOn(1, '00:20')
    ->timezone('Asia/Tokyo')
    ->withoutOverlapping()
    ->onOneServer()
    ->appendOutputTo($scheduleLogPath())
    ->runInBackground();
