<?php

namespace App\Http\Controllers\Admin\Json;

use App\Enums\DISK;
use App\Http\Controllers\Controller;
use App\Http\Support\PreviewReadFilter;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Settings;
use Throwable;

class FileManagerJson extends Controller
{
    /**
     * Root directory for file manager (absolute path).
     */
    private string $root;

    /** Max bytes returned by read() (text preview) */
    private int $maxPreviewBytes;

    public function __construct()
    {
        $this->root = rtrim(config('filemanager.root', storage_path('app/public')), DIRECTORY_SEPARATOR);
        $this->maxPreviewBytes = (int) config('filemanager.max_preview_bytes', 1024 * 1024); // 1 MB
        $this->ensureRootIsReady();
    }

    /**
     * Ensure $this->root exists and is writable.
     */
    private function ensureRootIsReady(): void
    {
        // Create if missing
        if (! is_dir($this->root)) {
            if (! @mkdir($this->root, 0775, true)) {
                abort(500, "FileManager root does not exist and could not be created: {$this->root}");
            }
        }
        // Try to make it writable (best effort)
        if (! is_writable($this->root)) {
            @chmod($this->root, 0775);
            if (! is_writable($this->root)) {
                abort(500, "FileManager root is not writable: {$this->root}");
            }
        }
    }

    /**
     * Before resolving paths, override root if request includes one.
     * Accepts ?root=<tenant> (query) OR body { root: <tenant> } for POST/PUT/DELETE.
     */
    private function setRootFromRequest(Request $request): void
    {
        // Try query first, then body (covers POST/PUT/DELETE where frontend sends root in payload)
        $raw = $request->query('root');
        if ($raw === null) {
            $raw = $request->input('root'); // <— this was missing
        }
        if ($raw === null || $raw === '') {
            return; // keep default $this->root
        }

        // sanitize: only last path segment
        $tenant = basename((string) $raw);

        // Resolve via disk so it respects filesystems.php config (tenant_settings.root)
        $this->root = rtrim(Storage::disk(DISK::SETTING->value)->path($tenant), DIRECTORY_SEPARATOR);
        $this->ensureRootIsReady();
    }

    /**
     * GET /api/backend/files
     * List files (optionally within a subdirectory `dir`).
     */
    public function index(Request $request)
    {
        $this->setRootFromRequest($request);
        $relativeDir = trim((string) $request->query('dir', ''), '/\\');
        $dirAbs = $this->resolvePath($relativeDir, true);

        if (! is_dir($dirAbs)) {
            return response()->json(['message' => 'Directory not found.'], 404);
        }

        $items = [];
        $handle = opendir($dirAbs);
        if ($handle === false) {
            return response()->json(['message' => 'Could not open directory.'], 500);
        }

        try {
            while (($entry = readdir($handle)) !== false) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $abs = $dirAbs.DIRECTORY_SEPARATOR.$entry;
                $rel = ltrim($relativeDir.'/'.$entry, '/');

                $isDir = is_dir($abs);
                $stat = @stat($abs);
                $mtime = $stat ? $stat['mtime'] ?? filemtime($abs) : @filemtime($abs);
                $size = $isDir ? null : (@filesize($abs) ?: 0);
                $mime = $isDir ? 'inode/directory' : $this->detectMime($abs);

                $items[] = [
                    'name' => $entry,
                    'path' => $rel,
                    'size' => $size,
                    'mtime' => (int) $mtime * 1000, // ms for JS
                    'mime' => $mime,
                    'is_dir' => $isDir,
                ];
            }
        } finally {
            closedir($handle);
        }

        return response()->json(['data' => $items]);
    }

    /**
     * GET /api/backend/files/raw?path=...
     */
    public function raw(Request $request)
    {
        $this->setRootFromRequest($request);
        $abs = $this->requireExistingFile($request);

        $response = response()->file($abs, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
        $response->setContentDisposition('inline', basename($abs));

        $mime = File::mimeType($abs) ?: $this->detectMime($abs);
        if ($mime && ! $response->headers->has('Content-Type')) {
            $response->headers->set('Content-Type', $mime);
        }

        return $response;
    }

    /**
     * GET /api/backend/files/download?path=...
     */
    public function download(Request $request)
    {
        $this->setRootFromRequest($request);
        $abs = $this->requireExistingFile($request);

        return response()->download($abs, basename($abs), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * GET /api/backend/files/read?path=...
     */
    public function read(Request $request)
    {
        $this->setRootFromRequest($request);
        $abs = $this->requireExistingFile($request);

        $mime = strtolower($this->detectMime($abs));
        $isTextLike =
          str_starts_with($mime, 'text/') ||
          $mime === 'application/json' ||
          str_ends_with($mime, '+json') ||
          in_array($mime, ['application/xml', 'application/javascript'], true);

        if (! $isTextLike) {
            return response()->json(['message' => 'Not a text file.'], 415);
        }

        $fp = @fopen($abs, 'rb');
        if ($fp === false) {
            return response()->json(['message' => 'Could not open file.'], 500);
        }
        try {
            $data = @fread($fp, $this->maxPreviewBytes);
        } finally {
            @fclose($fp);
        }
        $data = $data === false ? '' : $data;

        return response()->json(['text' => $this->toUtf8($data)]);
    }

    // ------------------------
    // Helpers
    // ------------------------

    /**
     * Resolve a relative path within the root; protect against traversal.
     * If $allowDir is true, the path may be a directory.
     */
    private function resolvePath(string $relative, bool $allowDir = false): string
    {
        $relative = trim($relative, '/\\');
        $joined = $this->root.($relative ? DIRECTORY_SEPARATOR.$relative : '');

        // Using realpath for existing items
        $resolved = realpath($joined);
        if ($resolved === false) {
            abort(404, ($allowDir ? 'Path not found.' : 'File not found.')." [root: {$this->root}]");
        }

        $rootReal = realpath($this->root) ?: $this->root;
        if (! Str::startsWith($resolved, $rootReal)) {
            abort(403, 'Forbidden path.');
        }

        if (! $allowDir && ! is_file($resolved)) {
            abort(404, 'Not a file.');
        }

        return $resolved;
    }

    private function requireExistingFile(Request $request): string
    {
        $request->validate(['path' => ['required', 'string']]);
        $relative = (string) $request->query('path', '');

        return $this->resolvePath($relative, false);
    }

    private function detectMime(string $abs): string
    {
        // Try Laravel's File first
        $laravel = File::mimeType($abs);
        if ($laravel) {
            return $laravel;
        }

        // Try PHP finfo
        if (function_exists('finfo_open')) {
            $f = @finfo_open(FILEINFO_MIME_TYPE);
            if ($f) {
                $mime = @finfo_file($f, $abs);
                @finfo_close($f);
                if ($mime) {
                    return $mime;
                }
            }
        }

        // Extension fallback
        $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));

        return match ($ext) {
            // --- Images ---
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'tif', 'tiff' => 'image/tiff',
            'bmp' => 'image/bmp',
            'ico' => 'image/x-icon',
            // --- Office Documents ---
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'odt' => 'application/vnd.oasis.opendocument.text',
            // --- Spreadsheets ---
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
            'csv' => 'text/csv; charset=utf-8',
            // --- Presentations ---
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'odp' => 'application/vnd.oasis.opendocument.presentation',
            // --- Archives & Compressed ---
            'zip' => 'application/zip',
            'tar' => 'application/x-tar',
            'gz', 'tgz' => 'application/gzip',
            'rar' => 'application/x-rar-compressed',
            '7z' => 'application/x-7z-compressed',
            // --- Code & Config ---
            'json' => 'application/json',
            'js' => 'application/javascript',
            'ts' => 'application/typescript',
            'xml' => 'application/xml',
            'yml', 'yaml' => 'text/yaml',
            'md' => 'text/markdown',
            'php' => 'text/x-php',
            'html', 'htm' => 'text/html',
            // --- Plain text & logs ---
            'txt', 'log' => 'text/plain; charset=utf-8',
            // --- Audio ---
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'ogg' => 'audio/ogg',
            'flac' => 'audio/flac',
            'm4a' => 'audio/mp4',
            // --- Video ---
            'mp4' => 'video/mp4',
            'mov' => 'video/quicktime',
            'avi' => 'video/x-msvideo',
            'mkv' => 'video/x-matroska',
            'webm' => 'video/webm',
            // --- Design / Creative ---
            'psd' => 'image/vnd.adobe.photoshop',
            'ai' => 'application/postscript', // Illustrator native (older), often .ai
            'eps' => 'application/postscript',
            'indd' => 'application/x-indesign',
            // --- Fonts ---
            'ttf' => 'font/ttf',
            'otf' => 'font/otf',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'eot' => 'application/vnd.ms-fontobject',
            // --- Default ---
            default => 'application/octet-stream',
        };
    }

    private function toUtf8(string $data): string
    {
        if (function_exists('mb_detect_encoding') && function_exists('mb_convert_encoding')) {
            $enc = @mb_detect_encoding(
                $data,
                ['UTF-8', 'SJIS-win', 'EUC-JP', 'ISO-2022-JP', 'JIS', 'ISO-8859-1', 'ASCII'],
                true,
            );
            if ($enc && strtoupper($enc) !== 'UTF-8') {
                return @mb_convert_encoding($data, 'UTF-8', $enc) ?: $data;
            }
        }

        return $data;
    }

    /**
     * POST /api/backend/.../filemanager/mkdir
     */
    public function mkdir(Request $request)
    {
        $this->setRootFromRequest($request);
        $data = $request->validate([
            'dir' => ['nullable', 'string'],
            'name' => ['required', 'string'],
        ]);

        $parentRel = trim((string) ($data['dir'] ?? ''), '/\\');
        $name = trim($data['name'], '/\\');

        if ($name === '' || $name === '.' || $name === '..') {
            return response()->json(['message' => 'Invalid folder name.'], 422);
        }

        $parentAbs = $this->resolvePath($parentRel, true);
        if (! is_dir($parentAbs)) {
            return response()->json(['message' => 'Parent directory not found.'], 404);
        }

        $dest = $parentAbs.DIRECTORY_SEPARATOR.$name;

        $rootReal = realpath($this->root) ?: $this->root;
        if (! Str::startsWith($parentAbs, $rootReal)) {
            return response()->json(['message' => 'Forbidden path.'], 403);
        }

        if (file_exists($dest)) {
            return response()->json(['message' => 'Already exists.'], 409);
        }

        if (! @mkdir($dest, 0775, false)) {
            return response()->json(['message' => 'Failed to create directory. Check permissions.'], 500);
        }

        return response()->json(['ok' => true, 'path' => ltrim($parentRel.'/'.$name, '/')]);
    }

    /**
     * POST /api/backend/.../filemanager/upload
     */
    public function upload(Request $request)
    {
        $this->setRootFromRequest($request);
        $data = $request->validate([
            'dir' => ['nullable', 'string'],
            'file' => ['required', 'file'],
        ]);

        /** @var UploadedFile $file */
        $file = $data['file'];
        $dirRel = trim((string) ($data['dir'] ?? ''), '/\\');
        $dirAbs = $this->resolvePath($dirRel, true);

        if (! is_dir($dirAbs)) {
            return response()->json(['message' => 'Target directory not found.'], 404);
        }

        $name = $file->getClientOriginalName();
        $target = $dirAbs.DIRECTORY_SEPARATOR.$name;

        if (file_exists($target)) {
            return response()->json(['message' => 'File already exists.'], 409);
        }

        // Ensure directory writable
        if (! is_writable($dirAbs)) {
            @chmod($dirAbs, 0775);
        }

        if (! $file->move($dirAbs, $name)) {
            return response()->json(['message' => 'Failed to store file. Check permissions.'], 500);
        }

        return response()->json(['ok' => true, 'path' => ltrim($dirRel.'/'.$name, '/')]);
    }

    /**
     * PUT /api/backend/.../filemanager/rename
     */
    public function rename(Request $request)
    {
        $this->setRootFromRequest($request);
        $data = $request->validate([
            'path' => ['required', 'string'],
            'name' => ['required', 'string'],
        ]);

        $abs = $this->resolvePath($data['path'], true); // allow dir
        $parent = dirname($abs);
        $newBase = trim($data['name'], '/\\');

        if ($newBase === '' || $newBase === '.' || $newBase === '..') {
            return response()->json(['message' => 'Invalid name.'], 422);
        }

        $dest = $parent.DIRECTORY_SEPARATOR.$newBase;
        if (file_exists($dest)) {
            return response()->json(['message' => 'Destination already exists.'], 409);
        }

        if (! @rename($abs, $dest)) {
            return response()->json(['message' => 'Failed to rename. Check permissions.'], 500);
        }

        $relParent = trim(dirname($data['path']), '/\\');
        $newRel = ltrim(($relParent ? $relParent.'/' : '').$newBase, '/');

        return response()->json(['ok' => true, 'path' => $newRel]);
    }

    /**
     * PUT /api/backend/.../filemanager/move
     * Params: src (file/dir relative), destDir (target dir relative)
     */
    public function move(Request $request)
    {
        $this->setRootFromRequest($request);
        $data = $request->validate([
            'src' => ['required', 'string'],
            'destDir' => ['required', 'string'],
        ]);

        $srcAbs = $this->resolvePath($data['src'], true);
        $dstAbs = $this->resolvePath($data['destDir'], true);

        if (! is_dir($dstAbs)) {
            return response()->json(['message' => 'Destination directory not found.'], 404);
        }

        $dest = $dstAbs.DIRECTORY_SEPARATOR.basename($srcAbs);
        if (file_exists($dest)) {
            return response()->json(['message' => 'Destination already exists.'], 409);
        }

        // Ensure dest dir writable
        if (! is_writable($dstAbs)) {
            @chmod($dstAbs, 0775);
        }

        if (! @rename($srcAbs, $dest)) {
            return response()->json(['message' => 'Failed to move. Check permissions.'], 500);
        }

        $newRel = ltrim(trim($data['destDir'], '/\\').'/'.basename($srcAbs), '/');

        return response()->json(['ok' => true, 'path' => $newRel]);
    }

    /**
     * DELETE /api/backend/.../filemanager/delete
     */
    public function delete(Request $request)
    {
        $this->setRootFromRequest($request);
        $data = $request->validate(['path' => ['required', 'string']]);

        $abs = $this->resolvePath($data['path'], true);
        if (is_dir($abs)) {
            if (! File::deleteDirectory($abs)) {
                return response()->json(['message' => 'Failed to delete directory. Check permissions.'], 500);
            }
        } else {
            if (! @unlink($abs)) {
                return response()->json(['message' => 'Failed to delete file. Check permissions.'], 500);
            }
        }

        return response()->json(['ok' => true]);
    }

    /**
     * GET /api/backend/.../filemanager/excel
     */
    public function excel(Request $request)
    {
        $this->setRootFromRequest($request);
        $abs = $this->requireExistingFile($request);

        $mime = strtolower((string) $this->detectMime($abs));
        $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));

        // Log basic file info
        log_message('[ExcelPreview] path='.$abs.' mime='.$mime.' ext='.$ext);

        $ok =
          in_array(
              $mime,
              [
                  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                  'application/vnd.ms-excel',
                  'application/vnd.oasis.opendocument.spreadsheet',
              ],
              true,
          ) || in_array($ext, ['xlsx', 'xls', 'ods'], true);

        if (! $ok) {
            log_message('[ExcelPreview] unsupported file');

            return response()->json(['message' => 'Not an Excel/ODS file.'], 415);
        }

        // ---- Security & parsing hardening ----
        // Block any network access from XML loaders (sheets, drawings, etc.)
        if (defined('LIBXML_NONET')) {
            if (method_exists(Settings::class, 'setLibXmlLoaderOptions')) {
                // Newer API: set libxml flags directly
                Settings::setLibXmlLoaderOptions(LIBXML_NONET);
            } elseif (method_exists(Settings::class, 'setLibXmlDisableEntityLoader')) {
                // Older API: disable external entity loader
                Settings::setLibXmlDisableEntityLoader(true);
            }
            // else: no available switch in this version; safely do nothing
        }

        // Limit read area
        $maxRows = 100;
        $maxCols = 50;
        $filter = new PreviewReadFilter($maxRows, $maxCols);

        // Create reader & tune options
        $reader = IOFactory::createReaderForFile($abs);

        // Avoid loading styles-heavy content; you only need values for preview
        if (method_exists($reader, 'setReadDataOnly')) {
            $reader->setReadDataOnly(true);
        }
        // Never include charts in preview
        if (method_exists($reader, 'setIncludeCharts')) {
            $reader->setIncludeCharts(false);
        }
        // Apply our range filter if supported
        if (method_exists($reader, 'setReadFilter')) {
            $reader->setReadFilter($filter);
        }

        log_message('[ExcelPreview] reader='.get_class($reader));

        try {
            $spreadsheet = $reader->load($abs);
        } catch (Throwable $e) {
            log_message('[ExcelPreview] load error', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to read spreadsheet.'], 500);
        }

        // Build response data (NO formula evaluation)
        $data = [];
        try {
            $sheets = $spreadsheet->getAllSheets();
            log_message('[ExcelPreview] sheetCount='.count($sheets));

            foreach ($sheets as $sheetIdx => $sheet) {
                $title = $sheet->getTitle();
                $highestRow = min($sheet->getHighestRow(), $maxRows);
                $highestCol = $sheet->getHighestColumn();
                $highestColIdx = min(Coordinate::columnIndexFromString($highestCol), $maxCols);

                log_message(
                    '[ExcelPreview] sheet#'.$sheetIdx.' "'.$title.'" size='.$highestRow.'x'.$highestColIdx,
                );

                $rows = [];
                for ($r = 1; $r <= $highestRow; $r++) {
                    $row = [];
                    for ($c = 1; $c <= $highestColIdx; $c++) {
                        $addr = Coordinate::stringFromColumnIndex($c).$r;
                        $cell = $sheet->getCell($addr);

                        // Show literal values; DO NOT calculate formulas in preview
                        // - If cell has a formula, return "=..." so users see it.
                        // - Otherwise, use raw value; for non-scalars fall back to formatted.
                        if ($cell && $cell->isFormula()) {
                            $value = '='.ltrim((string) $cell->getValue(), '=');
                        } else {
                            $raw = $cell ? $cell->getValue() : null;
                            if (is_scalar($raw) || $raw === null) {
                                $value = trim((string) $raw);
                            } else {
                                $value = trim((string) $cell->getFormattedValue());
                            }
                        }

                        // Optional: truncate very long strings for payload safety
                        if (is_string($value) && Str::length($value) > 2000) {
                            $value = Str::limit($value, 2000, '…');
                        }

                        $row[] = $value;
                    }
                    // Trim trailing empty cells for a cleaner preview
                    while (! empty($row) && end($row) === '') {
                        array_pop($row);
                    }
                    $rows[] = $row;
                }

                $data[] = ['name' => $title, 'rows' => $rows];
            }
        } catch (Throwable $e) {
            log_message('[ExcelPreview] iterate error', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to parse spreadsheet.'], 500);
        } finally {
            // Free memory
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
            unset($reader);
        }

        log_message('[ExcelPreview] done sheets='.count($data));

        return response()->json(['sheets' => $data]);
    }
}
