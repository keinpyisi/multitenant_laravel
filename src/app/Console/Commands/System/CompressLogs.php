<?php

namespace App\Console\Commands\System;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

/**
 * Compress log files older than N days with gzip so logs don't get too heavy.
 * Compressed files get a .gz extension; the original is removed after successful compression.
 */
class CompressLogs extends Command
{
    protected $signature = 'system:compress-logs
                            {--days=1 : Compress logs older than N days (default: 1)}
                            {--dry-run : List files that would be compressed without compressing}';

    protected $description = 'Compress log files older than N days with gzip to reduce disk usage.';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $dryRun = $this->option('dry-run');

        if ($days < 1) {
            $this->error('--days must be >= 1');

            return Command::FAILURE;
        }

        $cutoff = CarbonImmutable::now()->subDays($days)->startOfDay()->timestamp;
        $fs = new Filesystem;

        $dirs = [
            storage_path('logs'),
        ];

        $compressed = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($dirs as $logDir) {
            if (! $fs->isDirectory($logDir)) {
                continue;
            }

            $files = $fs->allFiles($logDir);

            foreach ($files as $file) {
                $path = $file->getPathname();
                $name = $file->getFilename();

                // Only .log files, skip already compressed
                if (! str_ends_with(strtolower($name), '.log')) {
                    continue;
                }

                if ($file->getMTime() >= $cutoff) {
                    $skipped++;

                    continue;
                }

                $gzPath = $path.'.gz';
                if ($fs->exists($gzPath)) {
                    $skipped++;

                    continue;
                }

                if ($dryRun) {
                    $this->line('[dry-run] would compress: '.$path);
                    $compressed++;

                    continue;
                }

                if ($this->compressFile($path, $gzPath, $fs)) {
                    $fs->delete($path);
                    $compressed++;
                } else {
                    $failed++;
                    $this->warn("Failed to compress: {$path}");
                }
            }
        }

        $this->info(sprintf(
            'Compressed=%d, skipped=%d, failed=%d (cutoff: older than %d day(s))',
            $compressed,
            $skipped,
            $failed,
            $days
        ));

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Compress a file with gzip (PHP zlib, works on Windows too).
     */
    private function compressFile(string $sourcePath, string $gzPath, Filesystem $fs): bool
    {
        if (! $fs->exists($sourcePath) || $fs->size($sourcePath) === 0) {
            return true;
        }

        try {
            $fp = fopen($sourcePath, 'rb');
            if ($fp === false) {
                return false;
            }

            $gz = gzopen($gzPath, 'wb9');
            if ($gz === false) {
                fclose($fp);

                return false;
            }

            $chunkSize = 1024 * 256; // 256KB
            while (! feof($fp)) {
                $chunk = fread($fp, $chunkSize);
                if ($chunk !== false && $chunk !== '') {
                    gzwrite($gz, $chunk);
                }
            }

            gzclose($gz);
            fclose($fp);

            return true;
        } catch (\Throwable) {
            if (isset($gz) && is_resource($gz)) {
                gzclose($gz);
            }
            if (isset($fp) && is_resource($fp)) {
                fclose($fp);
            }
            if ($fs->exists($gzPath)) {
                $fs->delete($gzPath);
            }

            return false;
        }
    }
}
