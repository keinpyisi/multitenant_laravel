<?php

namespace App\Console\Commands\System;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

class PruneLogs extends Command
{
    protected $signature = 'system:prune-logs {--days=7 : Delete logs older than N days}';

    protected $description = 'Prune large custom logs (e.g. schedule output) older than N days.';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        if ($days < 1) {
            $this->error('--days must be >= 1');

            return Command::FAILURE;
        }

        $cutoff = CarbonImmutable::now()->subDays($days)->startOfDay();
        $logDir = storage_path('logs');

        $fs = new Filesystem;
        if (! $fs->isDirectory($logDir)) {
            $this->warn("Log directory not found: {$logDir}");

            return Command::SUCCESS;
        }

        $deleted = 0;
        $scanned = 0;

        foreach ($fs->files($logDir) as $file) {
            $scanned++;
            $name = $file->getFilename();

            // Daily schedule output files we create, e.g. laravel-schedule-2026-03-12.log
            $scheduleDate = $this->dateFromDailyLogName($name, 'laravel-schedule-');
            if ($scheduleDate !== null) {
                if ($scheduleDate->lt($cutoff)) {
                    $fs->delete($file->getPathname());
                    $deleted++;
                }

                continue;
            }

            // If an old single file exists from legacy Task Scheduler redirection,
            // prune it once it's stale (by mtime) to avoid indefinite growth.
            if ($name === 'laravel-schedule.log') {
                $mtime = CarbonImmutable::createFromTimestamp($file->getMTime());
                if ($mtime->lt($cutoff)) {
                    $fs->delete($file->getPathname());
                    $deleted++;
                }
            }
        }

        $this->info("Scanned={$scanned}, deleted={$deleted}, cutoff<{$cutoff->toDateString()}>");

        return Command::SUCCESS;
    }

    private function dateFromDailyLogName(string $filename, string $prefix): ?CarbonImmutable
    {
        // Expected: "{$prefix}YYYY-MM-DD.log"
        if (! str_starts_with($filename, $prefix) || ! str_ends_with($filename, '.log')) {
            return null;
        }

        $datePart = substr($filename, strlen($prefix), -strlen('.log'));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $datePart)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $datePart)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
