<?php

namespace App\Http\Controllers\Admin\Json;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminLogsJson extends Controller
{
    /** Location of admin/laravel logs */
    protected function logsRoot(): string
    {
        return storage_path('logs');
    }

    /** Securely resolve a file path within logsRoot (prevents traversal) */
    protected function resolvePath(string $file): string
    {
        $root = realpath($this->logsRoot());
        abort_unless($root && is_dir($root), 404, 'Logs directory not found');

        // allow nested paths but keep them under root
        $candidate = realpath($root.DIRECTORY_SEPARATOR.$file);
        if ($candidate === false) {
            // realpath fails for e.g. rotated files that may not resolve; try direct join but verify prefix after realpath(dirname)
            $dir = realpath(dirname($root.DIRECTORY_SEPARATOR.$file));
            $candidate = $dir ? $dir.DIRECTORY_SEPARATOR.basename($file) : '';
        }

        $inRoot = $candidate && str_starts_with($candidate, $root.DIRECTORY_SEPARATOR);
        abort_unless($inRoot && is_file($candidate), 404, 'File not found');

        return $candidate;
    }

    /** GET /admin/logs */
    public function index(Request $request)
    {
        $root = $this->logsRoot();
        $files = [];

        if (is_dir($root)) {
            foreach (scandir($root) as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $path = $root.DIRECTORY_SEPARATOR.$name;
                if (! is_file($path)) {
                    continue;
                }

                $mtime = @filemtime($path) ?: 0;
                $size = @filesize($path) ?: 0;

                $files[] = [
                    'name' => $name,
                    'mtime' => $mtime,
                    'mtime_human' => Carbon::createFromTimestamp($mtime)->format('Y-m-d H:i'),
                    'size' => $size,
                    'size_human' => $this->formatBytes($size),
                ];
            }
        }

        // newest first
        usort($files, fn ($a, $b) => $b['mtime'] <=> $a['mtime']);

        return response()->json(['files' => $files]);
    }

    /** GET /admin/logs/{file}?page=&per_page=&grep= */
    public function show(Request $request, string $file)
    {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(1000, (int) $request->query('per_page', 200)));
        $grep = (string) $request->query('grep', '');

        $path = $this->resolvePath($file);

        // First pass: count filtered lines
        $total = $this->countFilteredLines($path, $grep);

        $pages = max(1, (int) ceil($total / $perPage));
        if ($page > $pages) {
            $page = $pages;
        }

        // Second pass: fetch the requested slice
        $offset = ($page - 1) * $perPage;
        $lines = $this->sliceFilteredLines($path, $grep, $offset, $perPage);

        return response()->json([
            'file' => basename($path),
            'lines' => $lines,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    /** GET /admin/logs/{file}/download?grep= */
    public function download(Request $request, string $file): StreamedResponse
    {
        $grep = (string) $request->query('grep', '');
        $path = $this->resolvePath($file);

        $downloadName = basename($path);
        if ($grep !== '') {
            $downloadName = preg_replace('/(\.log(\.\d+)?(\.txt)?(\.gz)?)$/i', '', $downloadName).'.filtered.log';
        }

        return response()->streamDownload(
            function () use ($path, $grep) {
                $fh = @fopen($path, 'rb');
                if (! $fh) {
                    return;
                }

                while (! feof($fh)) {
                    $line = fgets($fh);
                    if ($line === false) {
                        break;
                    }
                    $line = rtrim($line, "\r\n");
                    if ($this->lineMatches($line, $grep)) {
                        echo $line."\n";
                    }
                }
                fclose($fh);
            },
            $downloadName,
            [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ],
        );
    }

    // ---- helpers ----

    protected function formatBytes(int $bytes, int $precision = 1): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = $bytes > 0 ? floor(log($bytes, 1024)) : 0;
        $pow = min($pow, count($units) - 1);
        $val = $bytes / 1024 ** $pow;

        return number_format($val, $precision).' '.$units[$pow];
    }

    protected function looksLikeRegex(string $grep): bool
    {
        $g = trim($grep);

        // /.../flags  |...|flags  #...#flags  ~...~flags
        return (bool) preg_match('/^([#~\/|]).+\1[imsxuADSUXJ]*$/', $g);
    }

    protected function lineMatches(string $line, string $grep): bool
    {
        if ($grep === '' || $grep === null) {
            return true;
        }

        $g = trim($grep);

        if ($this->looksLikeRegex($g)) {
            $ok = @preg_match($g, '');
            if ($ok !== false) {
                return @preg_match($g, $line) === 1;
            }
            // fall through to plain if invalid regex
        }

        // plain case-insensitive contains
        return mb_stripos($line, $g) !== false;
    }

    protected function countFilteredLines(string $path, string $grep): int
    {
        $count = 0;
        $fh = @fopen($path, 'rb');
        if (! $fh) {
            return 0;
        }

        while (! feof($fh)) {
            $line = fgets($fh);
            if ($line === false) {
                break;
            }
            $line = rtrim($line, "\r\n");
            if ($this->lineMatches($line, $grep)) {
                $count++;
            }
        }

        fclose($fh);

        return $count;
    }

    /**
     * Read only the requested window of filtered lines.
     */
    protected function sliceFilteredLines(string $path, string $grep, int $offset, int $limit): array
    {
        $out = [];
        $matched = 0;

        $fh = @fopen($path, 'rb');
        if (! $fh) {
            return $out;
        }

        while (! feof($fh)) {
            $line = fgets($fh);
            if ($line === false) {
                break;
            }
            $line = rtrim($line, "\r\n");

            if (! $this->lineMatches($line, $grep)) {
                continue;
            }

            if ($matched >= $offset && count($out) < $limit) {
                $out[] = $line;
            }
            $matched++;

            if (count($out) >= $limit) {
                break;
            }
        }

        fclose($fh);

        return $out;
    }
}
