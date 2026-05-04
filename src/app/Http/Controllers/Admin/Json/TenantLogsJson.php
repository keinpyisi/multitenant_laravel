<?php

namespace App\Http\Controllers\Admin\Json;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Str;

final class TenantLogsJson extends Controller
{
    /** Root of tenant logs: storage/logs/tenants/{tenant} */
    private function baseDir(string $tenant): string
    {
        // normalize tenant slug to safe subset
        $tenant = trim($tenant);
        abort_if($tenant === '', 400, 'Invalid tenant.');
        abort_if(! preg_match('/^[A-Za-z0-9._-]+$/', $tenant), 400, 'Invalid tenant slug.');

        return storage_path('logs/tenants/'.$tenant.'/logs');
    }

    /** Resolve a filename safely under tenant dir */
    private function resolvePath(string $tenant, string $file): string
    {
        $root = realpath($this->baseDir($tenant)) ?: $this->baseDir($tenant);
        $path = realpath($root.DIRECTORY_SEPARATOR.$file);

        // Allow non-existing on Windows? For listing we use real files; for show/download it must exist
        abort_if(! $path || ! is_file($path), 404, 'Log not found.');

        // Ensure path is under root
        if (DIRECTORY_SEPARATOR === '\\') {
            // Windows is case-insensitive: normalize both
            $rootCmp = strtolower($root.DIRECTORY_SEPARATOR);
            $pathCmp = strtolower($path);
            abort_if(! Str::startsWith($pathCmp, $rootCmp), 403, 'Forbidden path.');
        } else {
            abort_if(! Str::startsWith($path, $root.DIRECTORY_SEPARATOR), 403, 'Forbidden path.');
        }

        return $path;
    }

    /** GET /api/backend/admin/logs?tenant=slug */
    public function index(Request $request)
    {
        $tenant = (string) $request->query('tenant', '');
        $dir = $this->baseDir($tenant);

        if (! is_dir($dir)) {
            // Return empty list if directory not yet created
            return response()->json(['data' => []]);
        }

        $dh = opendir($dir);
        if ($dh === false) {
            abort(500, 'Unable to open logs directory.');
        }

        $items = [];
        while (($entry = readdir($dh)) !== false) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $dir.DIRECTORY_SEPARATOR.$entry;
            if (! is_file($full)) {
                continue;
            }

            // You can restrict to *.log if desired
            // if (!preg_match('/\.log(\.\d+)?$/', $entry)) continue;

            $stat = @stat($full);
            $size = $stat ? $stat['size'] ?? filesize($full) : filesize($full);
            $mtime = $stat ? $stat['mtime'] ?? filemtime($full) : filemtime($full);

            $items[] = [
                'name' => $entry,
                'size' => (int) $size,
                'size_human' => $this->humanBytes((int) $size),
                'mtime' => (int) $mtime,
                'mtime_human' => date('Y-m-d H:i:s', (int) $mtime),
            ];
        }
        closedir($dh);

        // Newest first
        usort($items, fn ($a, $b) => $b['mtime'] <=> $a['mtime']);

        return response()->json(['data' => $items]);
    }

    /** GET /api/backend/admin/logs/{file}?tenant&grep&page&per_page */
    public function show(Request $request, string $file)
    {
        $tenant = (string) $request->query('tenant', '');
        $path = $this->resolvePath($tenant, $file);

        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(10, min(2000, (int) $request->query('per_page', 300)));
        $grep = trim((string) $request->query('grep', ''));

        // Compile regex (support /pattern/flags)
        $regex = null;
        if ($grep !== '') {
            $regex = $this->compileRegex($grep);
            if ($regex === null) {
                // invalid pattern: treat as no match
                return response()->json([
                    'data' => [
                        'lines' => [],
                        'total' => 0,
                        'page' => $page,
                        'per_page' => $perPage,
                        'file' => $this->fileMeta($path),
                    ],
                ]);
            }
        }

        // Stream through file once to count + page
        $total = 0;
        $linesOut = [];

        $fh = fopen($path, 'rb');
        if ($fh === false) {
            abort(500, 'Cannot open log.');
        }

        try {
            $start = ($page - 1) * $perPage + 1;
            $end = $page * $perPage;
            $n = 0;

            while (! feof($fh)) {
                $line = fgets($fh);
                if ($line === false) {
                    break;
                }

                if ($regex) {
                    if (! preg_match($regex, $line)) {
                        continue;
                    }
                }

                $total++;
                if ($total >= $start && $total <= $end) {
                    // Trim trailing newlines; keep original content
                    $linesOut[] = rtrim($line, "\r\n");
                }
                if ($total > $end) {
                    // we can break early after we collected this page
                    // but we still need total count for pagination → if you prefer exact total,
                    // remove this break and count till EOF (slower).
                    // For accuracy, let's continue counting:
                    // break;
                }
            }
        } finally {
            fclose($fh);
        }

        return response()->json([
            'data' => [
                'lines' => $linesOut,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'file' => $this->fileMeta($path),
            ],
        ]);
    }

    /** GET /api/backend/admin/logs/{file}/download?tenant */
    public function download(Request $request, string $file)
    {
        $tenant = (string) $request->query('tenant', '');
        $path = $this->resolvePath($tenant, $file);

        $name = basename($path);

        return Response::streamDownload(
            function () use ($path) {
                $out = fopen('php://output', 'wb');
                $in = fopen($path, 'rb');
                if ($in && $out) {
                    stream_copy_to_stream($in, $out);
                }
                if ($in) {
                    fclose($in);
                }
                if ($out) {
                    fclose($out);
                }
            },
            $name,
            [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ],
        );
    }

    // ---------- helpers ----------

    private function fileMeta(string $path): array
    {
        return [
            'name' => basename($path),
            'size' => (int) filesize($path),
            'size_human' => $this->humanBytes((int) filesize($path)),
            'mtime' => (int) filemtime($path),
            'mtime_human' => date('Y-m-d H:i:s', (int) filemtime($path)),
        ];
    }

    private function humanBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        $val = $bytes;
        while ($val >= 1024 && $i < count($units) - 1) {
            $val /= 1024;
            $i++;
        }

        return sprintf($i ? '%.1f %s' : '%d %s', $val, $units[$i]);
    }

    private function compileRegex(string $q): ?string
    {
        $q = trim($q);
        if ($q === '') {
            return null;
        }

        // detect /pattern/flags
        if (Str::startsWith($q, '/') && strrpos($q, '/') > 0) {
            $last = strrpos($q, '/');
            $body = substr($q, 1, $last - 1);
            $flags = substr($q, $last + 1);
            // PHP modifiers mapping: i,m,s,u,x,A,D,S,U,X (we'll allow i,m,s,u)
            $mods = '';
            if (strpos($flags, 'i') !== false) {
                $mods .= 'i';
            }
            if (strpos($flags, 'm') !== false) {
                $mods .= 'm';
            }
            if (strpos($flags, 's') !== false) {
                $mods .= 's';
            }
            if (strpos($flags, 'u') !== false) {
                $mods .= 'u';
            }
            $pattern = '/'.str_replace('/', '\/', $body).'/'.$mods;
        } else {
            // simple substring (case-insensitive)
            $pattern = '/'.preg_quote($q, '/').'/i';
        }

        // validate
        set_error_handler(function () {});
        $ok = @preg_match($pattern, '') !== false;
        restore_error_handler();

        return $ok ? $pattern : null;
    }
}
