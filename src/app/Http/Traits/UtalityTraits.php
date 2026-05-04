<?php

namespace App\Http\Traits;

use App\Enums\DISK;
use App\Http\Support\PreviewReadFilter;
use App\Models\Base\Tenant;
use App\Support\FileIOBenchmark;
use Exception;
use Illuminate\Bus\Batch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Imagick;
use ImagickException;
use ImagickPixel;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Calculation\Calculation;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Settings;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlsDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Throwable;
use ZipArchive;

trait UtalityTraits
{
    use DBTraits;
    use SQLiteConcurrencyTrait;

    /**
     * Generate a consistent cache key for tenant JSON files.
     */
    protected function getTenantJsonCacheKey(string $tenant, string $folder, string $file, ?int $mtime = null): string
    {
        $version = $mtime ? "v{$mtime}:" : '';

        return "tenant:{$tenant}:json:{$version}".sha1($folder.'/'.$file);
    }

    /**
     * Touch a directory to update its mtime (for cache invalidation).
     */
    protected function touchDirectory(string $path, string $disk = DISK::SETTING->value): void
    {
        try {
            if (Storage::disk($disk)->exists($path)) {
                $fullPath = Storage::disk($disk)->path($path);
                if (is_dir($fullPath)) {
                    touch($fullPath);
                }
            }
        } catch (Throwable $e) {
            // Log or ignore, as some drivers (S3) don't support directories/touch
            Log::warning("Failed to touch directory: {$path} on disk {$disk}: ".$e->getMessage());
        }
    }

    /**
     * Check if S3 storage is configured and available
     */
    protected function isS3Configured(): bool
    {
        return ! empty(config('filesystems.disks.s3.key'))
            && ! empty(config('filesystems.disks.s3.secret'))
            && ! empty(config('filesystems.disks.s3.region'))
            && ! empty(config('filesystems.disks.s3.bucket'));
    }

    /**
     * Get the appropriate storage disk based on S3 configuration
     *
     * @param  string  $defaultDisk  Default disk to use if S3 not configured
     */
    protected function getStorageDisk(string $defaultDisk = DISK::BACKEND->value): string
    {
        // Don't override SQLite disk
        if ($defaultDisk === DISK::SQLITE->value) {
            return $defaultDisk;
        }

        // Use S3 if configured
        if ($this->isS3Configured()) {
            return 's3';
        }

        return $defaultDisk;
    }

    protected function writePhpArray($path, $array)
    {
        $export = var_export($array, true);
        $content = "<?php\n\nreturn {$export};\n";
        File::put($path, $content);
    }

    protected ?ImageManager $imageManager = null;

    /**
     * Intervention Image の ImageManager インスタンスを返します。
     * Imagick 拡張が利用可能であれば ImagickDriver、GD 拡張が利用可能であれば GdDriver を使用します。
     * どちらの拡張も利用できない場合は RuntimeException を投げます。
     *
     * @return ImageManager 画像操作用マネージャ
     *
     * @throws RuntimeException 利用可能な画像ドライバが見つからない場合
     */
    protected function getImageManager(): ImageManager
    {
        if (! $this->imageManager) {
            if (extension_loaded('imagick')) {
                $this->imageManager = new ImageManager(driver: new ImagickDriver);
            } elseif (extension_loaded('gd')) {
                $this->imageManager = new ImageManager(driver: new GdDriver);
            } else {
                log_message('Neither GD nor Imagick extensions are available.');
                throw new RuntimeException('Neither GD nor Imagick extensions are available.');
            }
        }

        return $this->imageManager;
    }

    /**
     * Method send_api
     * Making the Standard API JSON Format
     *
     * @param  $status  $status [200,300,404]
     * @param  $data  $data [API Data to Sent]
     * @return JsonResponse
     */
    public function send_api($status, $data)
    {
        $request = request();
        $response = response()->json(
            [
                'status' => $status,
                'data' => $data,
                'expiration' => [
                    'token_expires_at' => $request->token_expires_at,
                    'token_expires_in_sec' => $request->token_expires_in,
                ],
            ],
            $status,
            [],
            JSON_INVALID_UTF8_IGNORE,
        );

        return $response;
    }

    /**
     * Send back formatted API error response and log it.
     *
     * @param  int  $status  HTTP status code
     * @param  string|Exception|array  $exception
     * @param  array|null  $formattedErrors
     * @param  int|null  $error_count
     * @return JsonResponse
     */
    public function error_send($status, $exception, $formattedErrors = null, $error_count = null)
    {
        $requestParams = request()->all();

        $message = is_array($exception)
          ? '検証エラーが発生しました。'
          : ($exception instanceof Exception
            ? $exception->getMessage()
            : (string) $exception);

        $result = [
            'status' => $status,
            'message' => $message,
        ];

        if (! is_null($error_count)) {
            $result['error_count'] = $error_count;
        }

        if (! is_null($formattedErrors)) {
            $result['formattedErrors'] = $formattedErrors;
        }

        $result['data']['request_params'] = $requestParams;

        if ($exception instanceof Exception) {
            $result['data']['exceptions'] = $exception->getMessage();
            $result['data']['stack_trace'] = $exception->getTraceAsString();
        } elseif (is_array($exception)) {
            $result['data']['errors'] = $exception;
        } else {
            $result['data']['exceptions'] = (string) $exception;
        }

        log_message('API Error: ', $result);

        // Sanitize UTF-8 to prevent JSON encoding errors
        $result = $this->sanitizeUtf8Recursive($result);

        return response()->json($result, $status);
    }

    /**
     * Recursively sanitize UTF-8 encoding in arrays and objects
     * Fixes malformed UTF-8 characters to prevent JSON encoding errors
     *
     * @param  mixed  $data
     * @return mixed
     */
    private function sanitizeUtf8Recursive($data)
    {
        if (is_array($data)) {
            $cleaned = [];
            foreach ($data as $key => $value) {
                $cleanKey = is_string($key) ? mb_convert_encoding($key, 'UTF-8', 'UTF-8') : $key;
                $cleaned[$cleanKey] = $this->sanitizeUtf8Recursive($value);
            }

            return $cleaned;
        }

        if (is_object($data)) {
            $cleaned = new \stdClass;
            foreach ($data as $key => $value) {
                $cleanKey = is_string($key) ? mb_convert_encoding($key, 'UTF-8', 'UTF-8') : $key;
                $cleaned->$cleanKey = $this->sanitizeUtf8Recursive($value);
            }

            return $cleaned;
        }

        if (is_string($data)) {
            // Remove any malformed UTF-8 sequences
            return mb_convert_encoding($data, 'UTF-8', 'UTF-8');
        }

        return $data;
    }

    /**
     * Configure the application for a specific tenant.
     *
     * This method sets up the necessary configuration for multi-tenancy,
     * including database schema, logging paths, and authentication settings.
     *
     * @param  string  $tenantSlug  The tenant's unique identifier/domain
     * @return Tenant The configured tenant model
     *
     * @throws Exception If the tenant cannot be found
     */
    protected function configureTenant($tenantSlug)
    {
        // Cache tenant lookup to reduce DB queries
        $tenant = Cache::remember("tenant:{$tenantSlug}", now()->addDays(15), function () use ($tenantSlug) {
            return Tenant::where('domain', $tenantSlug)->first(['id', 'database', 'domain']);
        });

        if (! $tenant) {
            throw new Exception(__('lang.not_found', ['type' => $tenantSlug]));
        }
        // Set tenant in the application container
        app()->instance('tenant', $tenant);
        $this->changeDB($tenant->database);
        $disk = Storage::disk(DISK::LOG->value);
        $logRelativeDir = "{$tenantSlug}/logs";

        // Ensure the directory exists
        if (! $disk->exists($logRelativeDir)) {
            $disk->makeDirectory($logRelativeDir);
        }

        // Absolute path to log file
        $logFilePath = $disk->path("{$logRelativeDir}/laravel.log");

        // Configure tenant-specific settings
        config([
            'database.connections.tenant.search_path' => $tenant->database,
            'auth.guards.tenant.provider' => 'tenants',
            'logging.channels.tenant' => [
                'driver' => 'daily',
                'path' => $logFilePath,
                'level' => 'debug',
                'days' => 14,
            ],
            'queue.tenant_id' => $tenant->id,
            'queue.tenant_slug' => $tenantSlug,
            'queue.tenant_connection' => 'tenant_'.$tenant->id,
        ]);

        return $tenant;
    }

    /**
     * 文字列が有効なJSON形式かどうかを判定します。
     *
     * @param  mixed  $string  判定対象の文字列
     * @return bool 有効なJSONなら true、そうでなければ false
     */
    public function isValidJson($string)
    {
        if (! is_string($string)) {
            return false;
        }

        json_decode($string);

        return json_last_error() === JSON_ERROR_NONE;
    }

    /**
     * 現在の処理がコンソール（例：cron ジョブ）で実行されているかを判定します。
     *
     * @return bool コンソール実行中なら true、それ以外は false
     */
    public function isConsole()
    {
        return app()->runningInConsole();
    }

    /**
     * JSONファイルを保存
     *
     * @param  string  $filename  ファイル名
     * @param  array  $data  保存するデータ
     * @param  string  $directory  保存ディレクトリ
     */
    public function saveJson(
        string $filename,
        array $data,
        string $directory = 'settings',
        string $disk = DISK::BACKEND->value,
        ?string $tenant = null,
    ): bool {
        $path = $this->getPath($directory, $filename);
        $jsonContent = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        $saved = FileIOBenchmark::wrapStorageOperation(
            fn () => Storage::disk($disk)->put($path, $jsonContent),
            'storage_put',
            $path,
            ['disk' => $disk, 'method' => 'saveJson', 'size_bytes' => strlen($jsonContent)]
        );

        if ($saved) {
            $tenant = $tenant ?? (current_tenant() ? current_tenant() : 'global');
            $key = $this->getTenantJsonCacheKey($tenant, $directory, $filename, null); // null mtime
            Cache::forget($key);
            // Any .json change may affect visibility/settings; clear all cache so config is fresh
            Artisan::call('cache:clear');
        }

        return $saved;
    }

    /**
     * 既存のJSONファイルを読み込み、指定データで更新して保存する
     *
     * @param  string  $filename  ファイル名
     * @param  array  $newData  更新または追加するデータ
     * @param  string  $directory  保存ディレクトリ
     * @param  string  $disk  ストレージディスク名（デフォルトはBACKEND）
     * @return bool 成功すればtrue、失敗すればfalse
     */
    public function updateJson(
        string $filename,
        array $newData,
        string $directory = 'settings',
        string $disk = DISK::BACKEND->value,
        ?string $tenant = null,
    ): bool {
        $tenant = $tenant ?? (current_tenant() ? current_tenant() : 'global');
        $path = $this->getPath($directory, $filename);

        try {
            $exists = FileIOBenchmark::wrapStorageOperation(
                fn () => Storage::disk($disk)->exists($path),
                'storage_exists',
                $path,
                ['disk' => $disk, 'method' => 'updateJson']
            );

            if (! $exists) {
                // ファイルがなければ新規作成として保存
                $saved = $this->saveJson($filename, $newData, $directory, $disk, $tenant);
                if ($saved) {
                    Artisan::call('cache:clear');
                }

                return $saved;
            }

            $currentJson = FileIOBenchmark::wrapStorageOperation(
                fn () => Storage::disk($disk)->get($path),
                'storage_get',
                $path,
                ['disk' => $disk, 'method' => 'updateJson']
            );
            $currentData = json_decode($currentJson, true);

            if ($currentData === null && json_last_error() !== JSON_ERROR_NONE) {
                // JSONデコード失敗
                \Log::error("Failed to decode JSON file at {$path} on disk {$disk}: ".json_last_error_msg());

                return false;
            }

            // 現在のデータと新しいデータをマージ（新しい値で上書き）
            $mergedData = array_merge($currentData, $newData);

            // 上書き保存
            $saved = $this->saveJson($filename, $mergedData, $directory, $disk, $tenant);
            if ($saved) {
                Artisan::call('cache:clear');
            }

            return $saved;
        } catch (Exception $e) {
            \Log::error("Failed to update JSON file at {$path} on disk {$disk}: ".$e->getMessage());

            return false;
        }
    }

    /**
     * JSONファイルを読み込み
     *
     * @param  string  $filename  ファイル名
     * @param  string  $directory  保存ディレクトリ
     */
    public function getJson(string $filename, string $directory = 'settings', string $disk = DISK::BACKEND->value): ?array
    {
        $path = $this->getPath($directory, $filename);

        $exists = FileIOBenchmark::wrapStorageOperation(
            fn () => Storage::disk($disk)->exists($path),
            'storage_exists',
            $path,
            ['disk' => $disk, 'method' => 'getJson']
        );

        if (! $exists) {
            return null;
        }

        $content = FileIOBenchmark::wrapStorageOperation(
            fn () => Storage::disk($disk)->get($path),
            'storage_get',
            $path,
            ['disk' => $disk, 'method' => 'getJson']
        );

        return json_decode($content, true);
    }

    /**
     * Get JSON data with caching, automatically invalidated by file modification time.
     *
     * @param  string  $filename  Filename
     * @param  string  $directory  Directory
     * @param  string  $disk  Disk name
     * @param  int  $ttl  Cache TTL in seconds (default 1 day)
     */
    public function getJsonCachedData(string $filename, string $directory = 'settings', string $disk = DISK::BACKEND->value, int $ttl = 15552000, ?string $useTenant = null): ?array
    {
        $tenant = $useTenant ?? (current_tenant() ? current_tenant() : 'global');

        // Check mtime for robustness
        try {
            if (! Storage::disk($disk)->exists($directory)) {
                return null;
            }
            $mtime = Storage::disk($disk)->lastModified($directory);
        } catch (Exception $e) {
            log_message('Cache is Null For Json', $e);
            $mtime = null;
        }
        $key = $this->getTenantJsonCacheKey($tenant, $directory, $filename, $mtime);

        return Cache::rememberForever($key, function () use ($filename, $directory, $disk) {
            return $this->getJson($filename, $directory, $disk);
        });
    }

    /**
     * JSONファイルから指定されたキーの特定の値を削除
     *
     * @param  string  $filename  ファイル名
     * @param  string  $dotKey  ドット記法のキー（例: 'domains'）
     * @param  mixed  $value  削除したい値
     * @param  string  $directory  ディレクトリ名
     * @param  string  $disk  ストレージディスク
     */
    public function deleteJsonValue(
        string $filename,
        string $dotKey,
        mixed $value,
        string $directory = 'settings',
        string $disk = 'tenant',
        ?string $tenant = null,
    ): bool {
        $tenant = $tenant ?? (current_tenant() ? current_tenant() : 'global');
        $existingData = $this->getJson($filename, $directory, $disk) ?? [];

        $targetArray = data_get($existingData, $dotKey);

        if (! is_array($targetArray)) {
            return false; // 削除対象が配列じゃない場合
        }

        // 値を削除（厳密な比較）
        $filtered = array_values(array_filter($targetArray, fn ($item) => $item !== $value));

        data_set($existingData, $dotKey, $filtered);

        return $this->saveJson($filename, $existingData, $directory, $disk, $tenant);
    }

    /**
     * JSONファイルを削除
     *
     * @param  string  $filename  ファイル名
     * @param  string  $directory  保存ディレクトリ
     */
    public function deleteJson(
        string $filename,
        string $directory = 'settings',
        string $disk = DISK::BACKEND->value,
        ?string $tenant = null,
    ): bool {
        $tenant = $tenant ?? (current_tenant() ? current_tenant() : 'global');
        $path = $this->getPath($directory, $filename);

        $exists = FileIOBenchmark::wrapStorageOperation(
            fn () => Storage::disk($disk)->exists($path),
            'storage_exists',
            $path,
            ['disk' => $disk, 'method' => 'deleteJson']
        );

        if ($exists) {
            $deleted = FileIOBenchmark::wrapStorageOperation(
                fn () => Storage::disk($disk)->delete($path),
                'storage_delete',
                $path,
                ['disk' => $disk, 'method' => 'deleteJson']
            );
            if ($deleted) {
                $tenant = $tenant ?? (current_tenant() ? current_tenant() : 'global');
                $key = $this->getTenantJsonCacheKey($tenant, $directory, $filename, null); // null mtime
                Cache::forget($key);
            }

            return $deleted;
        }

        return false;
    }

    /**
     * ファイルパスを取得
     *
     * @param  string  $directory  ディレクトリ
     * @param  string  $filename  ファイル名
     */
    private function getPath(string $directory, string $filename): string
    {
        // .jsonの拡張子がない場合は追加
        if (! str_ends_with($filename, '.json')) {
            $filename .= '.json';
        }

        return $directory.'/'.$filename;
    }

    /**
     * IMPORTファイルを読み込み
     *
     * @param  string  $filename  ファイル名
     * @param  string  $directory  保存ディレクトリ
     * @return string|null ファイルの内容、存在しない場合はnull
     */
    public function getImport(
        string $filename,
        string $directory = 'imports',
        string $disk = DISK::BACKEND->value,
    ): ?string {
        $path = $directory.'/'.$filename;

        $exists = FileIOBenchmark::wrapStorageOperation(
            fn () => Storage::disk($disk)->exists($path),
            'storage_exists',
            $path,
            ['disk' => $disk, 'method' => 'getImport']
        );

        if (! $exists) {
            return null;
        }

        $content = FileIOBenchmark::wrapStorageOperation(
            fn () => Storage::disk($disk)->get($path),
            'storage_get',
            $path,
            ['disk' => $disk, 'method' => 'getImport']
        );

        return $content;
    }

    /**
     * EXPORTファイルを読み込み
     *
     * @param  string  $filename  ファイル名
     * @param  string  $directory  保存ディレクトリ
     * @return string|null ファイルの内容、存在しない場合はnull
     */
    public function getExport(
        string $filename,
        string $directory = 'exports',
        string $disk = DISK::BACKEND->value,
    ): ?string {
        $path = $directory.'/'.$filename;

        $exists = FileIOBenchmark::wrapStorageOperation(
            fn () => Storage::disk($disk)->exists($path),
            'storage_exists',
            $path,
            ['disk' => $disk, 'method' => 'getExport']
        );

        if (! $exists) {
            return null;
        }

        $content = FileIOBenchmark::wrapStorageOperation(
            fn () => Storage::disk($disk)->get($path),
            'storage_get',
            $path,
            ['disk' => $disk, 'method' => 'getExport']
        );

        return $content;
    }

    /**
     * エクセルファイルを解析して配列に変換（堅牢版）
     *
     * - フィルタで最大行/列を制限（デフォ 5,000 x 200）
     * - 数式は計算せず文字列として扱う（プレビュー/インポートの安全性）
     * - ヘッダーをトリム＆正規化、重複はサフィックスで解決
     * - Excel日付シリアルを Y-m-d（or ISO8601）に変換
     * - 15桁超の数値や先頭0の数値文字列は文字列として保持
     * - メモリ解放を保証
     *
     * @param  string  $filePath  絶対パス
     * @param  int  $limitRows  最大行（ヘッダー除くデータ部の読み取り上限 + ヘッダー1行）
     * @param  int  $limitCols  最大列
     * @param  int  $headerRow  ヘッダー行（1始まり）
     * @param  string|null  $onlySheet  対象シート名（null ならアクティブシート）
     * @return array<array<string,mixed>>
     *
     * @throws \PhpOffice\PhpSpreadsheet\Exception
     * @throws \PhpOffice\PhpSpreadsheet\Reader\Exception
     */
    protected function parseExcel(
        string $filePath,
        int $limitRows = 5000,
        int $limitCols = 200,
        int $headerRow = 1,
        ?string $onlySheet = null,
    ): array {
        // 1) セキュリティ：libxmlの外部アクセス無効化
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

        // 2) リーダー作成（計算や装飾を読み込まない）
        $reader = IOFactory::createReaderForFile($filePath);
        if (method_exists($reader, 'setReadDataOnly')) {
            $reader->setReadDataOnly(true);
        }
        if (method_exists($reader, 'setIncludeCharts')) {
            $reader->setIncludeCharts(false);
        }

        // 3) 読み取りフィルタ（行・列制限）
        //    App\Http\Support\PreviewReadFilter を使っている想定。
        $filter = new PreviewReadFilter(
            $headerRow + $limitRows, // ヘッダー + データ
            $limitCols,
            1, // firstRow
            1, // firstCol
            [$headerRow], // ヘッダー行は常に含める
            $onlySheet,
        );
        if (method_exists($reader, 'setReadFilter')) {
            $reader->setReadFilter($filter);
        }

        // 4) 読み込み
        $spreadsheet = $reader->load($filePath);
        $sheet = $onlySheet ? $spreadsheet->getSheetByName($onlySheet) : $spreadsheet->getActiveSheet();
        if (! $sheet) {
            // 指定シートが見つからない場合は最初のシート
            $sheet = $spreadsheet->getSheet(0);
        }

        $data = [];

        // 5) 範囲決定
        $highestRow = $sheet->getHighestRow(); // 実際読み込まれた上限
        $highestColLetters = $sheet->getHighestColumn();
        $highestColIndex = min(Coordinate::columnIndexFromString($highestColLetters), $limitCols);

        // 6) ヘッダー抽出（空や重複の扱いを改善）
        $headers = [];
        $used = []; // header名の重複カウンタ
        for ($col = 1; $col <= $highestColIndex; $col++) {
            $addr = Coordinate::stringFromColumnIndex($col).$headerRow;

            $cell = $sheet->getCell($addr);
            // 数式は評価しない（そのまま「=...」文字列で扱う）
            $raw = $cell?->getValue();
            $val = is_scalar($raw) || $raw === null ? trim((string) $raw) : trim((string) $cell->getFormattedValue());

            // 空ヘッダーは列記号で補完（A, B, ...）
            if ($val === '') {
                $val = Coordinate::stringFromColumnIndex($col);
            }

            // BOM/制御文字除去＆正規化
            $val = preg_replace('/^\xEF\xBB\xBF/u', '', $val);
            $val = trim(preg_replace('/\s+/u', ' ', $val));

            // 重複は "見出し", "見出し (2)" のように解決
            $key = $val;
            if (isset($used[$key])) {
                $used[$key]++;
                $key .= ' ('.$used[$key].')';
            } else {
                $used[$key] = 1;
            }

            $headers[$col] = $key;
        }

        // 7) データ抽出（2行目以降、もしくは headerRow+1 から）
        $startRow = max($headerRow + 1, 1);
        for ($row = $startRow; $row <= $highestRow; $row++) {
            $rowData = [];
            $hasData = false;

            for ($col = 1; $col <= $highestColIndex; $col++) {
                if (! isset($headers[$col])) {
                    continue;
                }
                $addr = Coordinate::stringFromColumnIndex($col).$row;
                $cell = $sheet->getCell($addr);

                // 8) 値の正規化
                $value = $this->normalizeCellValue($cell, $sheet);

                $rowData[$headers[$col]] = $value;
                if ($value !== null && $value !== '') {
                    $hasData = true;
                }
            }

            if ($hasData) {
                $data[] = $rowData;
            }
        }

        // 9) メモリ解放
        $spreadsheet->disconnectWorksheets();
        unset($sheet, $spreadsheet, $reader);

        return $data;
    }

    /**
     * セルの値を安全に正規化
     * - 数式は評価せず "=..." 文字列のまま
     * - Excel 日付シリアル → 'Y-m-d'（必要に応じて ISO8601 に変更）
     * - 15桁超 or 先頭0の数値文字列は文字列保持
     */
    private function normalizeCellValue(
        ?Cell $cell,
        Worksheet $sheet,
    ) {
        if (! $cell) {
            return null;
        }

        // 式はそのまま
        if ($cell->isFormula()) {
            $v = (string) $cell->getValue(); // "=SUM(A1:A3)" 等

            return ltrim($v) === '' ? null : $v;
        }

        $raw = $cell->getValue();

        // null か空なら空文字扱い（列の存在は保つ）
        if ($raw === null) {
            return null;
        }

        // 数値日付（Excelシリアル）対応
        // セルが数値で、スタイルが日付/時刻なら PHP 日付に変換
        if (is_numeric($raw) && Date::isDateTime($cell)) {
            try {
                $phpDate = XlsDate::excelToDateTimeObject($raw);

                return $phpDate?->format('Y-m-d'); // 必要なら 'c' や 'Y-m-d H:i:s' に
            } catch (Throwable) {
                // フォールバック：formattedValue
            }
        }

        // 長い数値 or 先頭ゼロ → 文字列で保持（バーコード・JAN 等）
        if (is_string($raw)) {
            $trim = trim($raw);
            if ($trim === '') {
                return '';
            }
            if (preg_match('/^\d+$/', $trim)) {
                if (strlen($trim) > 15 || $trim[0] === '0') {
                    return $trim; // 文字列で保持
                }
            }

            return $trim;
        }

        // 数値/ブール等はそのまま
        if (is_scalar($raw)) {
            return $raw;
        }

        // その他は表示値
        return trim((string) $cell->getFormattedValue());
    }

    /**
     * CSVファイルを解析して配列に変換（UTF-8 / Shift-JIS / EUC-JP など自動判定）
     *
     * 仕様:
     * - Storage 上の CSV をストリームで開き、先頭チャンクで文字コードを推定
     * - UTF-8 以外なら iconv フィルタで UTF-8 に変換（SJIS-win/CP932 を想定）
     * - fgetcsv で 1 行ずつ安全に読み取り（ダブルクォート内改行・カンマ対応）
     * - 1 行目ヘッダ（UTF-8）を $columnMapping に照合してキー変換
     * - 空行はスキップ
     *
     * @param  string  $filePath  Storage 上のパス
     * @param  string  $modelClass  マッピング対象モデル（getColumnMapping で使用）
     * @param  string  $disk  Storage ディスク名（デフォルト: BACKEND）
     * @param  string  $delimiter  CSV 区切り文字（デフォルト: ,）
     * @param  string  $enclosure  囲い文字（デフォルト: "）
     * @param  string  $escape  エスケープ（デフォルト: \）
     * @return array<int,array<string,mixed>>
     *
     * @throws Exception
     */
    protected function parseCsv(
        string $filePath,
        string $modelClass,
        string $disk = DISK::BACKEND->value,
        string $delimiter = ',',
        string $enclosure = '"',
        string $escape = '\\',
    ): array {
        if (! Storage::disk($disk)->exists($filePath)) {
            throw new Exception(__('lang.not_found', ['type' => $filePath]));
        }

        $columnMapping = $this->getColumnMapping($modelClass);

        // ✅ NEW: read model csvMapping (for transform/default)
        $csvMapping = [];
        try {
            $m = new $modelClass;
            $csvMapping = is_array($m->csvMapping ?? null) ? $m->csvMapping ?? [] : [];
        } catch (Throwable $e) {
            $csvMapping = [];
        }

        $absPath = Storage::disk($disk)->path($filePath);

        $handle = @fopen($absPath, 'rb');
        if (! $handle) {
            throw new Exception(__('lang.fail_open', ['path' => $filePath]));
        }

        // Detect “looks like an image filename”
        $looksLikeImage = static function ($v): bool {
            if (! is_string($v) || $v === '') {
                return false;
            }

            // allow spaces and jp chars; just check trailing extension
            return (bool) preg_match('/\.(jpe?g|png|gif|webp|bmp|tiff?|svg|heic|heif|avif|psd)$/iu', trim($v));
        };

        try {
            // 1) Guess encoding (first 64KB)
            $sample = fread($handle, 65536) ?: '';
            rewind($handle);
            $encoding = $this->detectJapaneseEncoding($sample) ?? 'UTF-8';

            // 2) Convert to UTF-8 stream when needed
            if (strtoupper($encoding) !== 'UTF-8') {
                stream_filter_append($handle, "convert.iconv.$encoding/UTF-8", STREAM_FILTER_READ);
            }

            $data = [];
            $headers = null;

            // 3) Read by fgetcsv
            while (($values = fgetcsv($handle, 0, $delimiter, $enclosure, $escape)) !== false) {
                if ($this->isCsvLineEmpty($values)) {
                    continue;
                }

                if ($headers === null) {
                    // CLEAN **ALL** HEADER CELLS (BOM, CR, spaces, NBSP, controls)
                    $headers = array_map(function ($h) {
                        $h = (string) $h;
                        $h = $this->stripUtf8Bom($h);
                        $h = $this->stripTrailingCr($h);
                        $h = str_replace("\xC2\xA0", ' ', $h); // NBSP -> space
                        $h = trim($h);
                        $h = preg_replace('/^[\x00-\x1F\x7F]+|[\x00-\x1F\x7F]+$/', '', $h) ?? $h;

                        return $h;
                    }, $values);

                    continue;
                }

                // Value-side cleanup (CR etc.)
                $values = array_map([$this, 'stripTrailingCr'], $values);

                // 4) Map header → db_column
                $row = [];
                foreach ($values as $i => $value) {
                    if (! isset($headers[$i])) {
                        continue;
                    }
                    $srcKey = $headers[$i];
                    $dstKey = $columnMapping[$srcKey] ?? $srcKey; // fallback to original header

                    // Normalize data (＆ → &, － → -, NFC, etc.)
                    if (is_string($value)) {
                        $value = $this->stripTrailingCr($value);
                        $value = $this->normalize_image_name($value);
                    }

                    $row[$dstKey] = $value;
                }

                // ✅ 5) Apply transform/default based on model csvMapping
                if (! empty($csvMapping)) {
                    foreach ($csvMapping as $csvHeader => $conf) {
                        $dbCol = $conf['db_column'] ?? null;
                        if (! $dbCol) {
                            continue;
                        }

                        $val = $row[$dbCol] ?? null;

                        // normalize for transform matching
                        $valNorm = $val;
                        if (is_string($valNorm)) {
                            $valNorm = str_replace("\xC2\xA0", ' ', $valNorm); // NBSP
                            $valNorm = trim($valNorm);
                        }

                        // ---- transform ----
                        if (isset($conf['transform']) && is_array($conf['transform'])) {
                            if (is_string($valNorm) && array_key_exists($valNorm, $conf['transform'])) {
                                $val = $conf['transform'][$valNorm];
                            } elseif (is_string($val) && array_key_exists($val, $conf['transform'])) {
                                $val = $conf['transform'][$val];
                            }
                        }

                        // ---- default ----
                        $isEmpty = $val === null || (is_string($val) && trim($val) === '');
                        if ($isEmpty && array_key_exists('default', $conf)) {
                            $val = $conf['default'];
                        }

                        $row[$dbCol] = $val;
                    }
                }

                if ($this->isRowEmpty($row)) {
                    continue;
                }

                $data[] = $row;
            }

            return $data;
        } finally {
            fclose($handle);
        }
    }

    // Trim spaces, NBSP, and control chars around headers
    private function cleanHeaderWhitespace(string $s): string
    {
        // Replace NBSP with normal space, then trim and strip control chars
        $s = str_replace("\xC2\xA0", ' ', $s); // NBSP
        // Trim regular whitespace
        $s = trim($s);

        // Strip leading/trailing control chars (if any left)
        return preg_replace('/^[\x00-\x1F\x7F]+|[\x00-\x1F\x7F]+$/u', '', $s) ?? $s;
    }

    /**
     * Remove BOM if present (UTF-8 / UTF-16 / UTF-32)
     * Do this with raw byte checks — no regex, no unicode mode.
     */
    private function stripUtf8Bom(string $s): string
    {
        // UTF-8 BOM
        if (strncmp($s, "\xEF\xBB\xBF", 3) === 0) {
            return substr($s, 3);
        }

        // UTF-32 BE/LE and UTF-16 BE/LE BOMs (just in case the file was saved oddly)
        if (strncmp($s, "\x00\x00\xFE\xFF", 4) === 0) {
            return substr($s, 4);
        } // UTF-32 BE
        if (strncmp($s, "\xFF\xFE\x00\x00", 4) === 0) {
            return substr($s, 4);
        } // UTF-32 LE
        if (strncmp($s, "\xFE\xFF", 2) === 0) {
            return substr($s, 2);
        } // UTF-16 BE
        if (strncmp($s, "\xFF\xFE", 2) === 0) {
            return substr($s, 2);
        } // UTF-16 LE

        return $s;
    }

    /**
     * 行配列が「実質空か」を判定（null / 空文字のみ）
     *
     * @param  array<int, mixed>  $values
     */
    private function isCsvLineEmpty(array $values): bool
    {
        if ($values === null || $values === [null]) {
            return true;
        }
        if (count($values) === 1 && trim((string) $values[0]) === '') {
            return true;
        }
        // すべて空白のみなら空行扱い
        foreach ($values as $v) {
            if (trim((string) $v) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * 連想配列（1 行分）が実質空かを判定
     *
     * @param  array<string, mixed>  $row
     */
    private function isRowEmpty(array $row): bool
    {
        foreach ($row as $v) {
            if (! ($v === null || $v === '')) {
                return false;
            }
        }

        return true;
    }

    /**
     * 末尾の CR (\r) を除去（Windows 改行 CRLF の名残対策）
     */
    private function stripTrailingCr(string $s): string
    {
        return rtrim($s, "\r");
    }

    /**
     * 日本語 CSV で想定されるエンコーディングを推定
     * 戻り値例: "UTF-8", "SJIS-win", "CP932", "EUC-JP", "ISO-2022-JP", "ASCII"
     */
    private function detectJapaneseEncoding(string $sample): ?string
    {
        // mb_detect_encoding はヒューリスティック。優先順で配列を渡す。
        return mb_detect_encoding($sample, ['UTF-8', 'SJIS-win', 'CP932', 'EUC-JP', 'ISO-2022-JP', 'ASCII'], true) ?: null;
    }

    /**
     * データ配列をCSV形式に変換して保存
     *
     * @param  array  $data  エクスポートするデータ
     * @param  string  $modelClass  モデルクラス名（カラムマッピング用）
     * @param  string  $fileName  保存ファイル名（例: exports/users.csv）
     * @param  string  $disk  保存ディスク（デフォルト: backend）
     * @return string 保存されたCSVファイルのパス
     */
    protected function exportCsv(
        array $data,
        string $modelClass,
        string $fileName,
        string $disk = DISK::BACKEND->value,
    ): string {
        if (empty($data)) {
            throw new Exception(__('lang.no_data_to_export'));
        }

        $columnMapping = $this->getColumnMapping($modelClass);
        $reverseMapping = array_flip($columnMapping);

        // Ensure consistent column order
        $firstRow = $data[0];
        $columns = array_keys($firstRow);

        // Use header labels from reverse mapping (if available)
        $headers = array_map(function ($key) use ($reverseMapping) {
            return $reverseMapping[$key] ?? $key;
        }, $columns);

        // Build CSV content
        $csvLines = [];
        $csvLines[] = implode(',', $headers);

        foreach ($data as $row) {
            $line = [];
            foreach ($columns as $key) {
                $line[] = isset($row[$key]) ? '"'.str_replace('"', '""', $row[$key]).'"' : '';
            }
            $csvLines[] = implode(',', $line);
        }

        $csvContent = implode("\n", $csvLines);

        // Store file on disk
        Storage::disk($disk)->put($fileName, $csvContent);

        return $fileName;
    }

    public function saveAsExcel(
        array $data,
        string $filename,
        string $directory = 'exports',
        $disk = DISK::BACKEND->value,
    ): string {
        if (! str_ends_with(strtolower($filename), '.xlsx')) {
            $filename .= '.xlsx';
        }

        $path = $directory.'/'.$filename;
        $storage = Storage::disk($disk);
        $fullPath = $storage->path($path);

        if (! $storage->exists($directory)) {
            $storage->makeDirectory($directory);
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        if (! empty($data)) {
            // headers
            $headers = array_values(array_unique(array_keys(reset($data)))); // de-dup just in case
            $sheet->fromArray([$headers], null, 'A1', true);

            // data (batch for speed)
            $rows = [];
            foreach ($data as $row) {
                $rows[] = array_map(fn ($h) => $row[$h] ?? null, $headers);
            }
            $sheet->fromArray($rows, null, 'A2', true);

            // enforce text for long numeric strings / leading zeros
            foreach ($rows as $ri => $row) {
                $r = $ri + 2;
                foreach ($row as $ci => $val) {
                    if (is_string($val) && $val !== '' && preg_match('/^\d+$/', $val) && (strlen($val) > 15 || $val[0] === '0')) {
                        $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($ci + 1).$r, $val, DataType::TYPE_STRING);
                    } elseif ($val instanceof \DateTimeInterface) {
                        $sheet->setCellValueExplicit(
                            Coordinate::stringFromColumnIndex($ci + 1).$r,
                            XlsDate::PHPToExcel($val),
                            DataType::TYPE_NUMERIC,
                        );
                    }
                }
            }
        }

        $writer = new Xlsx($spreadsheet);
        if (method_exists($writer, 'setPreCalculateFormulas')) {
            $writer->setPreCalculateFormulas(false);
        }
        // disk caching where available
        if (method_exists($writer, 'setUseDiskCaching') && is_dir(storage_path('app/tmp-excel'))) {
            $writer->setUseDiskCaching(true, storage_path('app/tmp-excel'));
        }

        $writer->save($fullPath);

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return $path;
    }

    public function parseExcelWithStreamingWithPattern(
        string $filePath,
        array $pattern,
        callable $rowCallback,
        string $disk = DISK::BACKEND->value,
    ): void {
        // security: disallow external entity/network fetches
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

        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);
        if (method_exists($reader, 'setReadEmptyCells')) {
            $reader->setReadEmptyCells(false);
        }

        // limit read window to the area we actually need
        $maxColNumber = (int) $pattern['max_colnumber'];
        $startRow = (int) $pattern['start_row'];
        $headerRows = (array) $pattern['header_rows'];

        $fullPath = Storage::disk($disk)->path($filePath);
        $spreadsheet = $reader->load($fullPath);
        $worksheet = $spreadsheet->getSheetByName($pattern['sheet']) ?? $spreadsheet->getActiveSheet();

        // header build (merge multiple header rows, trim, collapse spaces)
        $headerRowData = array_fill(0, count($pattern['col']), '');
        foreach ($headerRows as $headerRowIndex) {
            $colIndex = 0;
            for ($c = 1; $c <= $maxColNumber; $c++) {
                if (! isset($pattern['col'][$colIndex])) {
                    $colIndex++;

                    continue;
                }
                $val = trim((string) $worksheet->getCell(Coordinate::stringFromColumnIndex($c).$headerRowIndex)->getValue());
                if ($val !== '') {
                    $headerRowData[$colIndex] = trim($headerRowData[$colIndex].' '.preg_replace('/\s+/u', ' ', $val));
                }
                $colIndex++;
            }
        }

        // iterate rows from startRow, stop at first entirely-empty tail stretch if desired
        $rowIterator = $worksheet->getRowIterator($startRow);
        foreach ($rowIterator as $row) {
            $rowIndex = $row->getRowIndex();
            $rowData = [];
            $rules = [];
            $customMessages = [];

            $empty = true;
            $colIndex = 0;

            for ($c = 1; $c <= $maxColNumber; $c++) {
                if (! isset($pattern['col'][$colIndex])) {
                    $colIndex++;

                    continue;
                }

                $cell = $worksheet->getCell(Coordinate::stringFromColumnIndex($c).$rowIndex);

                // do NOT execute formulas for safety/consistency
                $raw = $cell?->getValue();
                $value = is_scalar($raw) || $raw === null ? (string) $raw : (string) $cell->getFormattedValue();
                $value = trim($value);

                $column = $pattern['col'][$colIndex];
                $fieldName = $column['name'];
                $headerName = $headerRowData[$colIndex] ?: $fieldName;

                $rowData[$fieldName] = $value;
                if ($value !== '') {
                    $empty = false;
                }

                if (! empty($column['validation'])) {
                    $rules[$fieldName] = $column['validation'];
                    foreach (explode('|', $column['validation']) as $rule) {
                        $ruleName = explode(':', $rule)[0];
                        $customMessages[$fieldName.'.'.$ruleName] = __('lang.invalid_header_for_rule', [
                            'header' => $headerName,
                            'rule' => $ruleName,
                        ]);
                    }
                }

                $colIndex++;
            }

            if (! $empty) {
                $rowCallback($headerRowData, $rowData, $rowIndex, $rules, $customMessages);
            }
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);
    }

    public function parseExcelHeaderWithPattern(
        string $filePath,
        array $pattern,
        callable $callback,
        string $disk = DISK::BACKEND->value,
    ): void {
        // security
        if (defined('LIBXML_NONET')) {
            if (method_exists(Settings::class, 'setLibXmlLoaderOptions')) {
                Settings::setLibXmlLoaderOptions(LIBXML_NONET);
            } elseif (method_exists(Settings::class, 'setLibXmlDisableEntityLoader')) {
                Settings::setLibXmlDisableEntityLoader(true);
            }
        }

        $fullPath = Storage::disk($disk)->path($filePath);
        $reader = IOFactory::createReaderForFile($fullPath);
        $reader->setReadDataOnly(true);
        if (method_exists($reader, 'setReadEmptyCells')) {
            $reader->setReadEmptyCells(false);
        }

        $maxColNumber = (int) $pattern['max_colnumber'];
        $headerRows = (array) $pattern['header_rows'];

        $fullPath = Storage::disk($disk)->path($filePath);
        $spreadsheet = $reader->load($fullPath);
        $worksheet = $spreadsheet->getSheetByName($pattern['sheet']) ?? $spreadsheet->getActiveSheet();

        // ----------- read header only -----------
        $headerRowData = array_fill(0, count($pattern['col']), '');

        foreach ($headerRows as $headerRowIndex) {
            $colIndex = 0;

            for ($c = 1; $c <= $maxColNumber; $c++) {
                if (! isset($pattern['col'][$colIndex])) {
                    $colIndex++;

                    continue;
                }

                $val = trim((string) $worksheet->getCell(Coordinate::stringFromColumnIndex($c).$headerRowIndex)->getValue());

                // Debug log
                // log_message("ParseHeader: Row={$headerRowIndex} Col={$c} (idx={$colIndex}) Val='{$val}'");

                if ($val !== '') {
                    $headerRowData[$colIndex] = trim($headerRowData[$colIndex].' '.preg_replace('/\s+/u', ' ', $val));
                }

                $colIndex++;
            }
        }

        // send header only
        $callback($headerRowData);

        // cleanup
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);
    }

    public function exportLargeExcelViaCsv(
        string $filename,
        array $headers,
        callable $dataCallback,
        string $directory = 'exports',
        string $disk = DISK::BACKEND->value,
    ): string {
        if (! str_ends_with(strtolower($filename), '.xlsx')) {
            $filename .= '.xlsx';
        }

        $storage = Storage::disk($disk);
        $path = $directory.'/'.$filename;
        $fullPath = $storage->path($path);

        if (! $storage->exists($directory)) {
            $storage->makeDirectory($directory);
        }

        // temp csv
        $tmpDir = sys_get_temp_dir();
        $temp = tempnam($tmpDir, 'excel_export_');
        $csvFile = $temp.'.csv';
        @rename($temp, $csvFile);

        $handle = fopen($csvFile, 'w');
        if ($handle === false) {
            throw new RuntimeException('Failed to create temp CSV.');
        }

        // UTF-8 BOM (lets Excel detect UTF-8 properly)
        fwrite($handle, "\xEF\xBB\xBF");

        // header
        fputcsv($handle, $headers);

        $iteration = 0;
        $chunkSize = 5000;
        $totalRows = 0;

        try {
            do {
                $chunk = $dataCallback($iteration, $chunkSize);
                $n = is_countable($chunk) ? count($chunk) : 0;
                if ($n === 0) {
                    break;
                }

                foreach ($chunk as $row) {
                    // align by header order
                    $vals = [];
                    foreach ($headers as $h) {
                        $v = $row[$h] ?? '';
                        // avoid newlines breaking rows; Excel still shows them
                        if (is_string($v)) {
                            $v = str_replace(["\r\n", "\r"], "\n", $v);
                        }
                        $vals[] = $v;
                    }
                    fputcsv($handle, $vals);
                    $totalRows++;
                }

                $iteration++;
            } while (true);
        } finally {
            fclose($handle);
        }

        // convert CSV -> XLSX
        $csvReader = new Csv;
        $csvReader->setDelimiter(',')->setEnclosure('"')->setSheetIndex(0);
        $spreadsheet = $csvReader->load($csvFile);

        $sheet = $spreadsheet->getActiveSheet();
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet
            ->getStyle('A1:'.$lastCol.'1')
            ->getFont()
            ->setBold(true);

        $writer = new Xlsx($spreadsheet);
        if (method_exists($writer, 'setPreCalculateFormulas')) {
            $writer->setPreCalculateFormulas(false);
        }
        $writer->save($fullPath);

        // cleanup
        @unlink($csvFile);
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);
        gc_collect_cycles();

        return $path;
    }

    public function exportLargeExcelWithStreaming(
        string $filename,
        array $headers,
        callable $dataCallback,
        string $directory = 'exports',
        string $disk = DISK::BACKEND->value,
    ): string {
        if (! str_ends_with(strtolower($filename), '.xlsx')) {
            $filename .= '.xlsx';
        }

        $storage = Storage::disk($disk);
        $path = $directory.'/'.$filename;
        $fullPath = $storage->path($path);

        if (! $storage->exists($directory)) {
            $storage->makeDirectory($directory);
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        // headers
        $sheet->fromArray([$headers], null, 'A1', true);
        foreach (range(1, count($headers)) as $i) {
            $sheet
                ->getStyle(Coordinate::stringFromColumnIndex($i).'1')
                ->getFont()
                ->setBold(true);
        }

        $rowIndex = 2;
        $iteration = 0;
        $chunkSize = 1000;

        do {
            $chunk = $dataCallback($iteration, $chunkSize);
            $n = is_countable($chunk) ? count($chunk) : 0;
            if ($n === 0) {
                break;
            }

            // batch write rows for speed
            $rows = [];
            foreach ($chunk as $row) {
                $rows[] = array_map(fn ($h) => $row[$h] ?? '', $headers);
            }
            $sheet->fromArray($rows, null, 'A'.$rowIndex, true);

            // enforce text for long numeric strings / leading zeros (scan recent block only)
            for ($ri = 0; $ri < $n; $ri++) {
                $r = $rowIndex + $ri;
                foreach ($headers as $ci => $_) {
                    $addr = Coordinate::stringFromColumnIndex($ci + 1).$r;
                    $cell = $sheet->getCell($addr);
                    $val = $cell?->getValue();
                    if (is_string($val) && $val !== '' && preg_match('/^\d+$/', $val) && (strlen($val) > 15 || $val[0] === '0')) {
                        $cell->setValueExplicit($val, DataType::TYPE_STRING);
                    }
                }
            }

            $rowIndex += $n;

            // keep memory low
            Calculation::getInstance($spreadsheet)->clearCalculationCache();
            $sheet->garbageCollect();

            $iteration++;
        } while (true);

        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas(false);
        if (method_exists($writer, 'setUseDiskCaching')) {
            $tmp = storage_path('app/tmp-excel');
            if (! is_dir($tmp)) {
                @mkdir($tmp, 0775, true);
            }
            $writer->setUseDiskCaching(true, $tmp);
        }

        $writer->save($fullPath);

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);
        gc_collect_cycles();

        return $path;
    }

    /**
     * テナント固有のバッチジョブをディスパッチする
     *
     * このメソッドは、テナントコンテキストを保持したまま複数のジョブをバッチとして実行します。
     * テナント固有のキューを使用し、バッチの完了または失敗時にログを記録します。
     *
     * @param  array  $jobs  バッチ処理するジョブの配列
     * @param  string|null  $name  バッチの名前（指定しない場合はテナントスラグを含むデフォルト名が使用される）
     * @return Batch ディスパッチされたバッチインスタンス
     *
     * @throws Throwable バッチの作成中にエラーが発生した場合
     */
    public static function job_dispatch(array $jobs, $name = null)
    {
        $tenant = app('tenant');
        $tenantSlug = config('queue.tenant_slug') ?? $tenant->domain;
        $tenantSchema = $tenant->database;
        DBTraits::changeDB($tenantSchema);

        // Create batch
        $batch = Bus::batch($jobs)
            ->name($name ?? 'Tenant Batch: '.$tenantSlug)
            ->allowFailures()
            ->onConnection('database')
            ->onQueue('default');

        // Store only primitive values in closures
        $tenantSlugForClosure = $tenantSlug;

        $batch = $batch
            ->then(function ($batch) use ($tenantSlugForClosure) {
                Log::info('Batch completed for tenant: '.$tenantSlugForClosure);
            })
            ->catch(function ($batch, $e) use ($tenantSlugForClosure) {
                Log::error('Batch failed for tenant: '.$tenantSlugForClosure.' - '.$e->getMessage());
            });

        $dispatch = $batch->dispatch();
        Log::info($dispatch->id);

        return $dispatch;
    }

    /**
     * バッチジョブの進捗状況を確認する
     *
     * 指定されたバッチIDに基づいてバッチの現在の状態と進捗状況を取得し、
     * JSON形式でレスポンスを返します。
     *
     * @param  string  $batchId  確認するバッチのID
     * @return JsonResponse バッチの進捗情報を含むJSONレスポンス
     *
     * @throws Exception 指定されたIDのバッチが見つからない場合
     */
    public function checkJobBatchProgress($batchId)
    {
        $batch = Bus::findBatch($batchId);

        return response()->json([
            'id' => $batch->id,
            'name' => $batch->name,
            'total_jobs' => $batch->totalJobs,
            'pending_jobs' => $batch->pendingJobs,
            'failed_jobs' => $batch->failedJobs,
            'processed_jobs' => $batch->processedJobs(),
            'progress' => $batch->progress(),
            'finished' => $batch->finished(),
            'cancelled' => $batch->cancelled(),
        ]);
    }

    /**
     * ファイルをアップロード
     *
     * @param  UploadedFile  $file  アップロードされたファイル
     * @param  string  $directory  保存ディレクトリ
     * @param  string|null  $filename  カスタムファイル名（nullの場合は自動生成）
     * @param  string  $disk  ストレージディスク
     * @return array アップロード結果
     */
    protected function ensureSqliteDatabaseExists(string $connection = 'tenant_images'): void
    {
        $dbPath = config("database.connections.{$connection}.database");

        if (! file_exists($dbPath)) {
            touch($dbPath);
            $pdo = new \PDO("sqlite:{$dbPath}");
            $pdo->exec('
                CREATE TABLE IF NOT EXISTS tenant_files (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    tenant_name TEXT,
                    filename TEXT,
                    original_path TEXT,
                    mime_type TEXT,
                    data BLOB,
                    size INTEGER,
                    width INTEGER,
                    height INTEGER,
                    created_at DATETIME
                )
            ');
        } else {
            // Check for missing columns and add them if necessary
            $pdo = new \PDO("sqlite:{$dbPath}");

            // Check for tenant_name
            try {
                $pdo->exec('ALTER TABLE tenant_files ADD COLUMN tenant_name TEXT');
            } catch (Throwable $e) {
            }

            // Check for original_path
            try {
                $pdo->exec('ALTER TABLE tenant_files ADD COLUMN original_path TEXT');
            } catch (Throwable $e) {
            }

            // Check for width
            try {
                $pdo->exec('ALTER TABLE tenant_files ADD COLUMN width INTEGER');
            } catch (Throwable $e) {
            }

            // Check for height
            try {
                $pdo->exec('ALTER TABLE tenant_files ADD COLUMN height INTEGER');
            } catch (Throwable $e) {
            }
        }
    }

    public function upload(
        UploadedFile $file,
        string $directory = 'uploads',
        ?string $filename = null,
        string $disk = DISK::BACKEND->value,
        bool $bypassSqlite = false
    ): array {
        // Auto-switch to SQLITE disk if global flag is set and we're not explicitly using another special disk
        if (! $bypassSqlite && config('tenant.filesystem.use_sqlite_storage') === true && $disk === DISK::BACKEND->value) {
            $disk = DISK::SQLITE->value;
        }

        // Auto-switch to S3 if configured (unless SQLITE is already selected)
        if ($disk !== DISK::SQLITE->value) {
            $disk = $this->getStorageDisk($disk);
        }

        try {
            // ===== 300MB 制限（バイト）=====
            $MAX_BYTES = 300 * 1024 * 1024; // 314,572,800 bytes

            // 先に PHP 側のアップロードエラーをチェック（ini制限超過等）
            if ($file->getError() !== UPLOAD_ERR_OK) {
                throw new Exception('アップロードに失敗しました（エラーコード: '.$file->getError().'）。');
            }

            // サイズ取得＆検証
            $size = (int) $file->getSize(); // バイト
            if ($size > $MAX_BYTES) {
                // 人間可読表記
                $fmt = function (int $bytes): string {
                    return number_format($bytes / (1024 * 1024), 2).' MB';
                };
                throw new Exception(
                    'ファイルサイズが上限を超えています。最大: '.$fmt($MAX_BYTES).' / 実サイズ: '.$fmt($size),
                );
            }

            // オリジナル情報
            $originalName = $file->getClientOriginalName();
            $originalName = $this->normalize_image_name($originalName);
            $extension = $file->getClientOriginalExtension();
            $mimeType = $file->getMimeType();

            // ファイル名が未指定なら自動生成
            if (empty($filename)) {
                $filename = $this->generateFileName($originalName, $extension);
            } else {
                $filename = ! str_contains($filename, '.') ? $filename.'.'.$extension : $filename;
            }

            // 画像チェック＆寸法
            $isImage = $this->isImageFile($file);
            $imageInfo = $isImage ? $this->getUploadImageDimensions($file) : null;

            // =========================================================
            //  SQLITE BLOB MODE
            // =========================================================
            // Check format support
            $isPdf = strtolower($extension) === 'pdf';
            if ($disk === DISK::SQLITE->value && ($isImage || $isPdf)) {
                $this->ensureSqliteDatabaseExists('tenant_images');

                $content = '';
                // Compress Image
                if ($isImage) {
                    // Max dimensions & Quality
                    $maxWidth = 1920;
                    $quality = 80;

                    $manager = $this->getImageManager();
                    $img = $manager->read($file->getRealPath());

                    if ($img->width() > $maxWidth) {
                        $img->scale(width: $maxWidth);
                    }

                    // Encode to original format (or convert to jpeg/webp if desired)
                    $encoded = $img->toJpeg($quality); // force JPEG for consistent compression
                    $content = (string) $encoded;
                    $size = strlen($content);
                    $mimeType = 'image/jpeg';

                    // Update dimensions after resize
                    $imageInfo = [
                        'width' => $img->width(),
                        'height' => $img->height(),
                        'aspect_ratio' => $imageInfo['aspect_ratio'] ?? null,
                    ];
                } else {
                    // PDF - Store as is
                    $content = file_get_contents($file->getRealPath());
                }

                // Construct virtual original path for revert capability
                $virtualOriginalPath = current_tenant().'/'.$directory.'/'.$filename;

                $id = $this->sqliteInsert('tenant_files', [
                    'tenant_name' => current_tenant(),
                    'filename' => $filename,
                    'original_path' => $virtualOriginalPath,
                    'mime_type' => $mimeType,
                    'data' => $content,
                    'size' => $size,
                    'created_at' => now(),
                ]);

                log_message(' upload: Generated SQLite ID = '.$id);

                $storedPath = "db:{$id}/{$filename}";

                $result = [
                    'success' => true,
                    'path' => $storedPath,
                    'full_path' => url("tenant/{$storedPath}"), // Will align with route
                    'filename' => $filename,
                    'original_name' => $originalName,
                    'mime_type' => $mimeType,
                    'size' => $size,
                    'extension' => $extension,
                    'disk' => $disk,
                    'is_image' => $isImage,
                ];

                if ($isImage && $imageInfo) {
                    $result['image_width'] = $imageInfo['width'];
                    $result['image_height'] = $imageInfo['height'];
                    $result['image_dimensions'] = $imageInfo['width'].'x'.$imageInfo['height'];
                    $result['aspect_ratio'] = $imageInfo['aspect_ratio'];
                }

                return $result;
            } elseif ($disk === DISK::SQLITE->value) {
                // If SQLITE mode but not supported type, fallback to default backend disk
                $disk = $this->getStorageDisk(DISK::BACKEND->value);
            }

            // =========================================================
            //  STANDARD FILE STORAGE (Local or S3)
            // =========================================================

            // 保存
            $storedPath = Storage::disk($disk)->putFileAs(current_tenant().'/'.$directory, $file, $filename);

            // Generate appropriate URL/path based on disk type
            if ($disk === 's3') {
                // For S3, use a special prefix to indicate S3 storage
                $fullPath = Storage::disk($disk)->url($storedPath);
                // Store as s3::path for later retrieval
                $internalPath = "s3::{$storedPath}";
            } else {
                // For local storage, use standard path
                $fullPath = Storage::disk($disk)->url($storedPath);
                $internalPath = $storedPath;
            }

            // 結果
            $result = [
                'success' => true,
                'path' => $internalPath, // s3::path or regular path
                'full_path' => $fullPath, // Full URL
                'filename' => $filename,
                'original_name' => $originalName,
                'mime_type' => $mimeType,
                'size' => $size,
                'extension' => $extension,
                'disk' => $disk,
                'is_image' => $isImage,
            ];

            if ($isImage && $imageInfo) {
                $result['image_width'] = $imageInfo['width'];
                $result['image_height'] = $imageInfo['height'];
                $result['image_dimensions'] = $imageInfo['width'].'x'.$imageInfo['height'];
                $result['aspect_ratio'] = $imageInfo['aspect_ratio'];
            }

            return $result;
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * ファイルが画像かどうかを判定
     *
     * @param  UploadedFile  $file  アップロードされたファイル
     * @return bool 画像の場合はtrue
     */
    private function isImageFile(UploadedFile $file): bool
    {
        // MIMEタイプで判定
        $mimeType = $file->getMimeType();
        $imageMimeTypes = [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/bmp',
            'image/svg+xml',
            'image/webp',
            'image/tiff',
            'image/x-icon',
        ];

        return in_array($mimeType, $imageMimeTypes);
    }

    /**
     * 画像のサイズ（幅と高さ）を取得
     *
     * @param  UploadedFile  $file  アップロードされたファイル
     * @return array|null 画像サイズ情報（幅、高さ、アスペクト比）
     */
    protected function getUploadImageDimensions(UploadedFile $file): ?array
    {
        try {
            // 画像サイズを取得
            $tempPath = $file->getRealPath();
            if ($tempPath && file_exists($tempPath)) {
                $imageSize = getimagesize($tempPath);
                if ($imageSize) {
                    $width = $imageSize[0];
                    $height = $imageSize[1];
                    $aspectRatio = $width > 0 && $height > 0 ? round($width / $height, 2) : 0;

                    return [
                        'width' => $width,
                        'height' => $height,
                        'aspect_ratio' => $aspectRatio,
                    ];
                }
            }

            return null;
        } catch (Exception $e) {
            // エラーが発生した場合はnullを返す
            return null;
        }
    }

    /**
     * サムネイル画像を作成して保存し、保存パスを返す
     *
     * @param  string  $sourcePath  元画像の保存パス（Storage経由）
     * @param  string  $savePath  サムネイル画像の保存先パス（Storage経由）
     * @param  string  $disk  使用するストレージディスク名（デフォルト: tenant）
     * @param  int|null  $width  サムネイルの幅（省略可）
     * @param  int|null  $height  サムネイルの高さ（省略可）
     */
    protected function createThumbnail(
        string $sourcePath,
        string $savePath,
        string $disk = DISK::BACKEND->value,
        ?int $width = null,
        ?int $height = null,
    ) {
        $useSqlite = filter_var(config('tenant.filesystem.use_sqlite_storage'), FILTER_VALIDATE_BOOLEAN);
        if (! empty($sourcePath)) {
            $blob = null;

            if (str_starts_with($sourcePath, 'db:')) {
                $id = explode('/', substr($sourcePath, 3), 2)[0] ?? null;
                if ($id) {
                    $fileRecord = $this->sqliteSelect('tenant_files', 'id', $id);
                    $blob = $fileRecord?->data;
                }
            } else {
                if (! Storage::disk($disk)->exists($sourcePath)) {
                    log_message("Image source not found: {$sourcePath}");
                    throw new RuntimeException("Image source not found: {$sourcePath}");
                }
                $blob = Storage::disk($disk)->get($sourcePath);
            }

            if (! $blob) {
                log_message("Image source data is empty or not found: {$sourcePath}");
                throw new RuntimeException("Image source data is empty or not found: {$sourcePath}");
            }

            log_message('Image Source: '.$sourcePath);

            // Read the source bytes from Storage
            // (Already fetched into $blob above)

            // Default bounding box if none supplied (matches your 400x400 behavior)
            $targetW = $width ?? 400;
            $targetH = $height ?? 400;

            // Prefer native Imagick path for highest quality (Lanczos), otherwise fallback to Intervention
            if (extension_loaded('imagick')) {
                try {
                    $im = new Imagick;
                    $im->setBackgroundColor(new ImagickPixel('transparent'));

                    // Read image from blob
                    if (! $im->readImageBlob($blob)) {
                        log_message('Imagick readImageBlob failed');
                        throw new RuntimeException('Failed to read original image (Imagick).');
                    }

                    // Auto-orient using EXIF, if present
                    try {
                        $im->autoOrient();
                    } catch (ImagickException $e) {
                    }

                    // Optional: trim borders (works for transparent or near-solid edges)
                    try {
                        $im->trimImage(0);
                    } catch (ImagickException $e) {
                    }

                    // Compute target size while preserving aspect ratio and preventing upscaling
                    $origW = $im->getImageWidth();
                    $origH = $im->getImageHeight();
                    if ($origW <= 0 || $origH <= 0) {
                        throw new RuntimeException('Invalid source dimensions.');
                    }
                    $scale = min($targetW / $origW, $targetH / $origH, 1.0);
                    $newW = (int) floor($origW * $scale);
                    $newH = (int) floor($origH * $scale);

                    // Resize with high-quality Lanczos
                    if ($scale < 1.0) {
                        // blur parameter ~1.0 is typical; adjust 0.8–1.2 if you want slightly sharper/softer
                        $im->resizeImage($newW, $newH, Imagick::FILTER_LANCZOS, 1.0, true);
                    }

                    // Flatten over white if there is transparency (JPEG doesn’t support alpha)
                    if ($im->getImageAlphaChannel()) {
                        $tmp = new Imagick;
                        $tmp->newImage($newW, $newH, new ImagickPixel('white'));
                        $tmp->setImageColorspace($im->getImageColorspace());
                        $tmp->compositeImage($im, Imagick::COMPOSITE_DEFAULT, 0, 0);
                        $im->clear();
                        $im->destroy();
                        $im = $tmp;
                    }

                    // Output as progressive JPEG, strip metadata
                    $im->setImageFormat('jpeg');
                    $im->setInterlaceScheme(Imagick::INTERLACE_JPEG);
                    $im->setImageCompression(Imagick::COMPRESSION_JPEG);
                    $im->setImageCompressionQuality(90);
                    try {
                        $im->stripImage();
                    } catch (ImagickException $e) {
                    }

                    // Write to Storage (only if NOT using SQLite)
                    $jpegBlob = $im->getImagesBlob();
                    if (! $useSqlite) {
                        Storage::disk($disk)->put($savePath, $jpegBlob);
                    }

                    $im->clear();
                    $im->destroy();

                    return $savePath;
                } catch (Throwable $e) {
                    // fall through to Intervention fallback if Imagick path fails for any reason
                    log_message("Imagick path failed: {$e->getMessage()} — falling back to Intervention.");
                }
            }

            // ---- Fallback: Intervention Image (GD or Imagick driver) ----
            $image = $this->getImageManager()->read($blob);

            // Auto-orient if supported (Intervention v2: orientate(); v3: orient())
            if (method_exists($image, 'orient')) {
                $image->orient();
            } elseif (method_exists($image, 'orientate')) {
                $image->orientate();
            }

            // Trim if supported in your Intervention version
            if (method_exists($image, 'trim')) {
                try {
                    $image->trim();
                } catch (Throwable $e) {
                }
            }

            // Resize: prefer scaleDown (keeps aspect & prevents upscaling) if available
            if (method_exists($image, 'scaleDown')) {
                $image->scaleDown(width: $targetW, height: $targetH);
            } else {
                $image->resize($targetW, $targetH, function ($c) {
                    $c->aspectRatio();
                    $c->upsize();
                });
            }

            // Encode to JPEG (progressive if supported), quality 90
            if (method_exists($image, 'toJpeg')) {
                $encoded = (string) $image->toJpeg(90);
            } else {
                // Intervention v2 style
                $encoded = (string) $image->encode('jpg', 90);
            }

            if ($useSqlite) {
                $this->ensureSqliteDatabaseExists('tenant_images');

                // Ensure filename is safe
                $filename = basename($savePath);
                $virtualPath = current_tenant().'/'.dirname($savePath).'/'.$filename;

                $id = $this->sqliteInsert('tenant_files', [
                    'tenant_name' => current_tenant(),
                    'filename' => $filename,
                    'original_path' => $virtualPath,
                    'mime_type' => 'image/jpeg',
                    'data' => $encoded,
                    'size' => strlen($encoded),
                    'created_at' => now(),
                ]);

                log_message(' generateThumbnail: Generated SQLite ID = '.$id);

                return "db:{$id}/{$filename}";
            }

            Storage::disk($disk)->put($savePath, $encoded);

            return $savePath;
        }
    }

    public function normalizeBracketedKeys(array $flat): array
    {
        $result = [];

        foreach ($flat as $key => $value) {
            if (preg_match('/^(\w+)\[(\d+)\]$/', $key, $matches)) {
                $base = $matches[1];
                $index = (int) $matches[2];
                $result[$base][$index] = $value;
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * アップロードされたZIPファイルを解凍する
     *
     * @param  array  $uploadResult  アップロード処理の戻り値（uploadメソッドの返り値）
     * @param  string  $extractTo  解凍先のディレクトリ名（デフォルト: 'imported'）
     * @return array 解凍結果
     */
    public function unzipFile(array $uploadResult, string $extractTo = 'imported'): array
    {
        try {
            set_time_limit(300);

            if (! $uploadResult['success']) {
                return ['success' => false, 'error' => __('lang.upload_failed')];
            }
            if (strtolower($uploadResult['extension'] ?? '') !== 'zip') {
                return ['success' => false, 'error' => __('lang.not_zip_file')];
            }

            $disk = $uploadResult['disk'];
            $zipPath = Storage::disk($disk)->path($uploadResult['path']);

            $zipDir = dirname($uploadResult['path']);
            $extractRelativePath = $zipDir.'/'.$extractTo.'_'.now()->timestamp;
            $extractPath = Storage::disk($disk)->path($extractRelativePath);
            log_message('Unzip '.$extractPath);

            if (! file_exists($extractPath)) {
                mkdir($extractPath, 0755, true);
            }

            // Do the actual extraction (your existing logic)
            $ok = $this->open_zipfile($zipPath, $extractPath);
            if (! $ok) {
                return ['success' => false, 'error' => __('lang.unzip_failed')];
            }

            // IMPORTANT: fix filenames to UTF-8 so Flysystem won’t crash later
            try {
                $this->recodeExtractedFilenamesToUtf8($extractPath);
            } catch (Throwable $e) {
                log_message(' recodeExtractedFilenamesToUtf8 failed: '.$e->getMessage());
            }

            // Return both absolute and storage-relative paths for convenience
            return [
                'success' => true,
                'message' => __('lang.unzip_success'),
                'path' => $extractPath, // absolute (full filesystem path)
                'storage_relative' => $extractRelativePath, // like 'fuji/imports/products/imported_...'
                'disk' => $disk,
            ];
        } catch (Exception $e) {
            log_message($e);
            throw $e;
        }
    }

    /**
     * Recursively convert ALL filenames & directory names under $root to UTF-8 (NFC).
     * If `convmv` is available, use it (fast, CP932→UTF-8, NFC). Then do a pass to
     * normalize image filenames only via $this->normalize_image_name().
     * Otherwise, perform a portable PHP pass (depth-first) and also normalize images.
     *
     * Image-only normalization target extensions (case-insensitive):
     * jpg, jpeg, png, gif, webp, bmp, tif, tiff, svg, heic, heif, avif, psd
     *
     * @param  string  $root  Absolute filesystem path (e.g. Storage::disk($disk)->path(...))
     * @return array{success:bool, method:string, renamed:int, skipped:int, notes:array<int,string>}
     */
    private function recodeExtractedFilenamesToUtf8(string $root): array
    {
        $notes = [];
        $renamed = 0;
        $skipped = 0;

        if (! is_dir($root)) {
            return [
                'success' => false,
                'method' => 'none',
                'renamed' => 0,
                'skipped' => 0,
                'notes' => ["Not a directory: {$root}"],
            ];
        }

        // -------- Helpers (local closures) --------
        $normalizeNFC = static function (string $s): string {
            if (class_exists(\Normalizer::class)) {
                $n = \Normalizer::normalize($s, \Normalizer::FORM_C);
                if (is_string($n)) {
                    return $n;
                }
            }

            return $s;
        };

        $decodeBest = static function (string $raw) use ($normalizeNFC): string {
            // Keep if already valid UTF-8 without replacement char
            if (mb_check_encoding($raw, 'UTF-8') && strpos($raw, '�') === false) {
                return $normalizeNFC($raw);
            }
            foreach (['SJIS-win', 'CP932', 'EUC-JP', 'ISO-2022-JP'] as $enc) {
                $t = @mb_convert_encoding($raw, 'UTF-8', $enc);
                if (is_string($t) && $t !== '' && mb_check_encoding($t, 'UTF-8')) {
                    return $normalizeNFC($t);
                }
            }

            // Last resort
            return $normalizeNFC(@mb_convert_encoding($raw, 'UTF-8', 'UTF-8') ?: $raw);
        };

        $sanitizeGeneric = static function (string $name): string {
            // Replace path breakers; prefer visual full-width slash/backslash/yensign to avoid making paths
            $name = strtr($name, [
                '/' => '／',
                '\\' => '＼',
                '¥' => '￥',
            ]);
            // Drop ASCII control chars
            $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? $name;
            // Collapse weird spacing
            $name = preg_replace('/[ \t\r\n]+/u', ' ', $name) ?? $name;

            // Trim trailing/leading space & dots to avoid Windows issues
            return trim($name, " .\t\n\r\0\x0B");
        };

        $isImage = static function (string $basename): bool {
            // Accept common image (and layered) formats; case-insensitive / Unicode-safe
            return (bool) preg_match('/\.(?:jpe?g|png|gif|webp|bmp|tiff?|svg|heic|heif|avif|psd)$/iu', $basename);
        };

        $uniquePath = static function (string $dir, string $targetBase): string {
            $dst = $dir.DIRECTORY_SEPARATOR.$targetBase;
            if (! file_exists($dst)) {
                return $dst;
            }
            $i = 1;
            $stem = $targetBase;
            $ext = '';
            if (preg_match('/^(.*?)(\.[^.]+)$/u', $targetBase, $m)) {
                $stem = $m[1];
                $ext = $m[2];
            }
            do {
                $dst = $dir.DIRECTORY_SEPARATOR."{$stem} ({$i}){$ext}";
                $i++;
            } while (file_exists($dst));

            return $dst;
        };

        $applyImageOnlyNormalization = function (string $root) use (&$renamed, &$skipped, &$notes, $isImage, $uniquePath) {
            $flags = \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_SELF;
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, $flags),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );

            foreach ($it as $info) {
                /** @var \SplFileInfo $info */
                $src = $info->getPathname();
                $dir = dirname($src);
                $base = basename($src);

                // Only normalize "image" files
                if (! $isImage($base)) {
                    $skipped++;

                    continue;
                }

                // Call the project's image filename normalizer
                $norm = $this->normalize_image_name($base);

                if ($norm === $base) {
                    $skipped++;

                    continue;
                }

                $dst = $uniquePath($dir, $norm);
                if (@rename($src, $dst)) {
                    $renamed++;
                } else {
                    $notes[] = "Image rename failed: {$src} → {$dst}";
                }
            }
        };

        // ---------- 1) Fast path: convmv (CP932 → UTF-8, recursive, NFC) ----------
        $hasConvmv =
          trim((string) @shell_exec('PATH=$PATH:/usr/bin:/bin command -v convmv >/dev/null 2>&1; echo $?')) === '0';
        if ($hasConvmv) {
            // --nosmart: do not skip names that just look like UTF-8
            // --nfc: normalize to NFC
            // --notest: actually perform changes
            $cmd = 'convmv -r -f cp932 -t utf-8 --nosmart --nfc --notest '.escapeshellarg($root).' 2>&1';
            @exec($cmd, $out, $rc);
            $notes[] = 'convmv output: '.implode("\n", (array) $out);

            // After convmv, do a pass that normalizes image names only
            $applyImageOnlyNormalization($root);

            if ($rc === 0) {
                $notes[] = ' convmv: filenames converted to UTF-8 (recursive).';

                return [
                    'success' => true,
                    'method' => 'convmv',
                    'renamed' => $renamed,
                    'skipped' => $skipped,
                    'notes' => $notes,
                ];
            }
            $notes[] = ' convmv failed; falling back to PHP pass.';
        }

        // ---------- 2) Portable PHP pass (recursive, depth-first) ----------
        @setlocale(LC_CTYPE, 'ja_JP.UTF-8', 'C.UTF-8', 'en_US.UTF-8');

        $flags = \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_SELF;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, $flags),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($it as $info) {
            /** @var \SplFileInfo $info */
            $src = $info->getPathname();
            $dir = dirname($src);
            $base = basename($src);

            // Decode to UTF-8 + NFC; do generic sanitization
            $decoded = $decodeBest($base);
            $clean = $sanitizeGeneric($decoded);

            // For image files only, apply project-level normalization
            if ($isImage($clean)) {
                $clean = $this->normalize_image_name($clean);
            }

            // Skip if unchanged
            if ($clean === $base) {
                $skipped++;

                continue;
            }

            $dst = $uniquePath($dir, $clean);

            if (@rename($src, $dst)) {
                $renamed++;
            } else {
                $notes[] = "Rename failed: {$src} → {$dst}";
            }
        }

        $notes[] = 'PHP: filenames converted to UTF-8 (recursive) & images normalized.';

        return [
            'success' => true,
            'method' => 'php',
            'renamed' => $renamed,
            'skipped' => $skipped,
            'notes' => $notes,
        ];
    }

    /**
     * After convmv, sanitize odd characters and ensure no collisions remain (recursive).
     * Updates $renamed/$skipped counters and appends to $notes.
     */
    private function postSanitizeFilenames(string $root, int &$renamed, int &$skipped, array &$notes): void
    {
        $normalize = static function (string $s): string {
            if (class_exists('\Normalizer')) {
                $n = \Normalizer::normalize($s, \Normalizer::FORM_C);
                if (is_string($n)) {
                    return $n;
                }
            }

            return $s;
        };

        $sanitize = static function (string $name) use ($normalize): string {
            $name = $normalize($name);
            $name = strtr($name, ['/' => '／', '\\' => '＼', '¥' => '￥']);
            $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? $name;
            $name = preg_replace('/[ \t\r\n]+/u', ' ', $name) ?? $name;

            return trim($name, " .\t\n\r\0\x0B");
        };

        $flags = \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_SELF;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, $flags),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($it as $info) {
            $src = $info->getPathname();
            $dir = dirname($src);
            $base = basename($src);
            $clean = $sanitize($base);

            if ($clean === $base) {
                $skipped++;

                continue;
            }

            $dst = $dir.DIRECTORY_SEPARATOR.$clean;
            if (file_exists($dst)) {
                $i = 1;
                $stem = $clean;
                $ext = '';
                if (preg_match('/^(.*?)(\.[^.]+)$/u', $clean, $m)) {
                    $stem = $m[1];
                    $ext = $m[2];
                }
                do {
                    $dst = $dir.DIRECTORY_SEPARATOR."{$stem} ({$i}){$ext}";
                    $i++;
                } while (file_exists($dst));
            }

            if (@rename($src, $dst)) {
                $renamed++;
            } else {
                $notes[] = "Post-sanitize rename failed: {$src} → {$dst}";
            }
        }
    }

    /**
     * ZIP / 7z file extraction (Windows / Linux / macOS)
     * - Linux/AL2023: tries unar → 7z → unzip (-O sjis-win) → PHP ZipArchive+recode
     */
    public function open_zipfile(string $path, ?string $folder = null): bool
    {
        if (! is_file($path)) {
            log_message(__('lang.not_found', ['type' => 'File']).$path);

            return false;
        }
        if ($folder === null) {
            $folder = rtrim(dirname($path), '/\\').'/'.basename($path, '.zip').'/';
        }

        if (! is_dir($folder) && ! @mkdir($folder, 0775, true)) {
            log_message(" Cannot create dst folder: {$folder}");

            return false;
        }

        $os = PHP_OS_FAMILY;
        $ok = false;

        // ---- Windows ----
        if ($os === 'Windows') {
            $sevenZip = trim((string) shell_exec('where 7z 2>NUL'));
            if ($sevenZip === '' || ! is_file($sevenZip)) {
                foreach (['C:\\Program Files\\7-Zip\\7z.exe', 'C:\\Program Files (x86)\\7-Zip\\7z.exe'] as $cand) {
                    if (is_file($cand)) {
                        $sevenZip = $cand;
                        break;
                    }
                }
            }
            if ($sevenZip && is_file($sevenZip)) {
                $cmd = '"'.$sevenZip.'" x -y -o'.escapeshellarg($folder).' '.escapeshellarg($path);
                exec($cmd, $out, $rc);
                $ok = $rc === 0;
                if (! $ok) {
                    log_message("7z failed rc={$rc}");
                }
            } else {
                $ps =
                  'PowerShell -NoProfile -Command "Expand-Archive -Force -LiteralPath '.
                  escapeshellarg($path).
                  ' -DestinationPath '.
                  escapeshellarg($folder).
                  '"';
                exec($ps, $out, $rc);
                $ok = $rc === 0;
                if (! $ok) {
                    log_message("Expand-Archive failed rc={$rc}");
                }
            }

            if (! $ok) {
                log_message(' Falling back to ZipArchive+recode (Windows)');

                return $this->extractZipWithRecode($path, $folder, [
                    'stripCommonRoot' => true, // auto remove redundant folder if all entries share one
                    'wrapIfFlat' => true, // wrap flat ZIPs in a folder
                ]);
            }

            return true;
        }

        // ---- Linux / macOS ----
        // 1) Try unar
        $hasUnar = exec('PATH=$PATH:/usr/bin:/bin:/usr/local/bin which unar >/dev/null 2>&1; echo $?') === '0';
        if ($hasUnar) {
            $cmd =
              'LANG=ja_JP.UTF-8 LC_ALL=ja_JP.UTF-8 unar -D -f --encoding cp932 '.
              escapeshellarg($path).
              ' -o '.
              escapeshellarg($folder);
            exec($cmd, $out, $rc);
            $ok = $rc === 0;
            if (! $ok) {
                log_message("unar failed rc={$rc}");
            }
        }

        // 2) Try 7z (priority before unzip)
        if (! $ok) {
            $has7z = exec('PATH=$PATH:/usr/bin:/bin:/usr/local/bin which 7z >/dev/null 2>&1; echo $?') === '0';
            if ($has7z) {
                $cmd = 'LANG=ja_JP.UTF-8 LC_ALL=ja_JP.UTF-8 7z x -y -o'.escapeshellarg($folder).' '.escapeshellarg($path);
                exec($cmd, $out, $rc);
                $ok = $rc === 0;
                if (! $ok) {
                    log_message("7z failed rc={$rc}");
                }
            }
        }

        // 3) Try unzip -O (only if 7z not available or failed)
        // if (!$ok) {
        //   exec('unzip -hh 2>&1', $checkUnzip, $codeUnzip);
        //   $hasO = false;
        //   foreach ($checkUnzip as $line) {
        //     if (strpos($line, '-O charset') !== false) {
        //       $hasO = true;
        //       break;
        //     }
        //   }
        //   if ($hasO) {
        //     $cmd =
        //       'LANG=ja_JP.UTF-8 LC_ALL=ja_JP.UTF-8 unzip -O sjis-win ' .
        //       escapeshellarg($path) .
        //       ' -d ' .
        //       escapeshellarg($folder);
        //     exec($cmd, $out, $rc);
        //     $ok = $rc === 0;
        //     if (!$ok) {
        //       log_message("unzip -O failed rc={$rc}");
        //     }
        //   }
        // }

        // 4) Final fallback: PHP ZipArchive
        if (! $ok) {
            log_message(' Falling back to ZipArchive+recode');

            return $this->extractZipWithRecode($path, $folder);
        }

        return true;
    }

    /**
     * Extract a ZIP with proper filename recoding (UTF-8/CP932/CP437), handling LZMA/ZSTD/etc via 7z.
     * - When falling back to 7z, match files by CRC32+size and rename to UTF-8 normalized paths from the ZIP directory.
     * - Normalizes to NFC, strips zero-width/BOM, converts full-width ASCII, avoids path traversal, unique-ifies collisions.
     * - Preserves mtimes and supports options: stripCommonRoot, wrapIfFlat, wrapperName, preserveMtime, skipSymlinks, password.
     * - Applies $this->normalize_image_name() **only to image basenames** (jpg/png/gif/webp/bmp/tif/tiff/svg/heic/heif/avif/psd).
     */
    private function extractZipWithRecode(string $zipPath, string $dstDir, array $opts = []): bool
    {
        $opts = array_merge(
            [
                'stripCommonRoot' => true,
                'wrapIfFlat' => false,
                'wrapperName' => null,
                'preserveMtime' => true,
                'skipSymlinks' => true,
                'password' => null, // optional password
            ],
            $opts,
        );

        // ---------- helpers ----------
        $ensureDir = function (string $path): void {
            if (! is_dir($path)) {
                @mkdir($path, 0775, true);
            }
            @chmod($path, 0775);
        };

        $safeJoin = function (string $base, string $rel): string {
            $rel = ltrim(str_replace('\\', '/', $rel), '/');
            $parts = array_filter(explode('/', $rel), static fn ($p) => $p !== '' && $p !== '.' && $p !== '..');

            return rtrim($base, '/\\').DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $parts);
        };

        $uniquePath = function (string $path): string {
            if (! file_exists($path)) {
                return $path;
            }
            $dir = dirname($path);
            $base = pathinfo($path, PATHINFO_FILENAME);
            $ext = pathinfo($path, PATHINFO_EXTENSION);
            for ($i = 2; ; $i++) {
                $cand = $dir.DIRECTORY_SEPARATOR.$base." ({$i})".($ext !== '' ? ".{$ext}" : '');
                if (! file_exists($cand)) {
                    return $cand;
                }
            }
        };

        $decodeRawName = function (string $rawBytes): string {
            if (@mb_check_encoding($rawBytes, 'UTF-8')) {
                return $rawBytes;
            }
            foreach (['CP932', 'CP437', 'Windows-1252'] as $enc) {
                $trial = @iconv($enc, 'UTF-8//IGNORE', $rawBytes);
                if (is_string($trial) && $trial !== '' && @mb_check_encoding($trial, 'UTF-8')) {
                    return $trial;
                }
            }

            return $rawBytes;
        };

        $repairDisplayedName = function (string $name): string {
            if (mb_check_encoding($name, 'UTF-8')) {
                return $name;
            }
            foreach (['Windows-1252', 'CP932', 'CP437'] as $src) {
                $trial = @mb_convert_encoding($name, 'UTF-8', $src);
                if (is_string($trial) && $trial !== '') {
                    return $trial;
                }
            }

            return $name;
        };

        $mkTmpDir = function (string $prefix = 'zip_ext_'): string {
            $base = sys_get_temp_dir();
            for ($i = 0; $i < 16; $i++) {
                $p = $base.DIRECTORY_SEPARATOR.$prefix.bin2hex(random_bytes(4));
                if (@mkdir($p, 0700)) {
                    return $p;
                }
            }
            throw new RuntimeException('Failed to create temp directory');
        };

        $isDirStat = function (?array $stat, ?string $nameUtf8 = null): bool {
            if ($nameUtf8 && str_ends_with($nameUtf8, '/')) {
                return true;
            }
            if (isset($stat['external_attributes'])) {
                $mode = ($stat['external_attributes'] >> 16) & 0xF000;
                if ($mode === 0x4000) {
                    // S_IFDIR
                    return true;
                }
            }

            // Some zips mark dirs as zero-byte entries
            return isset($stat['size'], $stat['comp_size']) && (int) $stat['size'] === 0 && (int) $stat['comp_size'] === 0;
        };

        $isSymlinkStat = function (?array $stat): bool {
            if (! isset($stat['external_attributes'])) {
                return false;
            }
            $mode = ($stat['external_attributes'] >> 16) & 0xF000;

            return $mode === 0xA000; // S_IFLNK
        };

        $sevenZipAvailable = function (): bool {
            $bin = trim((string) @shell_exec('command -v 7z 2>/dev/null'));

            return $bin !== '';
        };

        $sevenZipExtractAll = function (string $zipPath, string $tmpDir, ?string $password = null): bool {
            $bin = trim((string) @shell_exec('command -v 7z 2>/dev/null'));
            if ($bin === '') {
                return false;
            }
            // Force JP UTF-8 locale and try CP932 codepage handling to help 7z
            $final =
              'env LANG=ja_JP.UTF-8 LC_ALL=ja_JP.UTF-8 '.
              escapeshellarg($bin).
              ' x -y -mcp=932 '.
              ($password ? '-p'.escapeshellarg($password).' ' : '').
              '-o'.
              escapeshellarg($tmpDir).
              ' '.
              escapeshellarg($zipPath).
              ' 2>&1';
            $out = [];
            $rc = 0;
            @exec($final, $out, $rc);
            if ($rc !== 0) {
                log_message(" 7z failed rc={$rc}: ".implode("\n", $out));

                return false;
            }

            return true;
        };

        $normalizeNFC = static function (string $s): string {
            if (class_exists(\Normalizer::class)) {
                $n = \Normalizer::normalize($s, \Normalizer::FORM_C);
                if (is_string($n)) {
                    return $n;
                }
            }

            return $s;
        };

        $isImageBase = static function (string $basename): bool {
            return (bool) preg_match('/\.(?:jpe?g|png|gif|webp|bmp|tiff?|svg|heic|heif|avif|psd)$/iu', $basename);
        };

        $normalizePathForZipRel = function (string $rel, bool $imageOnly) use ($isImageBase): string {
            // Split into components and normalize dirs vs file-basename separately
            $parts = array_values(
                array_filter(explode('/', str_replace('\\', '/', $rel)), fn ($p) => $p !== '' && $p !== '.' && $p !== '..'),
            );
            if (empty($parts)) {
                return '';
            }
            $last = array_pop($parts);

            // Directories: generic normalization using image_name (safe on components)
            $parts = array_map(fn ($p) => $this->normalize_image_name($p), $parts);

            // File: optionally image-only normalization
            if ($imageOnly && $isImageBase($last)) {
                $last = $this->normalize_image_name($last);
            } else {
                // Apply light generic normalization anyway for non-images
                $last = $this->normalize_image_name($last);
            }

            array_push($parts, $last);

            return implode('/', $parts);
        };

        // ---------- start ----------
        $ensureDir($dstDir);

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            log_message(" Zip open failed: {$zipPath}");

            return false;
        }
        if (! empty($opts['password'])) {
            @$zip->setPassword($opts['password']);
        }

        $haveRaw = \defined('ZipArchive::FL_ENC_RAW');
        $haveStreamIndex = method_exists($zip, 'getStreamIndex');

        // Pass 1: collect names & detect common root + unsupported compression + CRC map
        $normNames = [];
        $hasTopLevelFiles = false;
        $unsupportedFound = false;
        $unsupportedMethods = [9 /* DEFLATE64 */, 14 /* LZMA */, 93 /* ZSTD */, 95 /* XZ */, 98 /* PPMd */];

        // CRC map: "crcHex:size" => list of [desiredRel, mtime]
        $crcMap = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $haveRaw ? $zip->getNameIndex($i, ZipArchive::FL_ENC_RAW) : $zip->getNameIndex($i);
            if (! is_string($name) || $name === '') {
                continue;
            }

            $nameUtf8 = $haveRaw ? $decodeRawName($name) : $repairDisplayedName($name);
            $nameUtf8 = $normalizeNFC($nameUtf8);
            if ($nameUtf8 === '' || $nameUtf8 === '.' || $nameUtf8 === '..') {
                continue;
            }

            $isDir = str_ends_with($nameUtf8, '/');
            $trim = $isDir ? rtrim($nameUtf8, '/') : $nameUtf8;
            $trim = ltrim(str_replace('\\', '/', $trim), '/');
            if ($trim === '') {
                continue;
            }

            $normNames[$i] = $trim;
            if (strpos($trim, '/') === false && ! $isDir) {
                $hasTopLevelFiles = true;
            }

            $stat = $zip->statIndex($i);
            if ($stat) {
                $cm = $stat['comp_method'] ?? null;
                $crc = $stat['crc'] ?? null;
                $sz = $stat['size'] ?? null;
                $mt = $stat['mtime'] ?? null;

                if (is_int($cm) && in_array($cm, $unsupportedMethods, true)) {
                    $unsupportedFound = true;
                }
                if (! $isDir && is_int($crc) && is_int($sz)) {
                    $crcHex = strtolower(str_pad(dechex($crc), 8, '0', STR_PAD_LEFT));
                    $crcMap[$crcHex.':'.$sz][] = [
                        'raw' => $trim, // finalize later after commonRoot known
                        'mtime' => is_int($mt) ? $mt : null,
                    ];
                }
            }
        }

        $commonRoot = null;
        if (! empty($normNames)) {
            $firstSegments = array_map(static function ($p) {
                $pos = strpos($p, '/');

                return $pos === false ? $p : substr($p, 0, $pos);
            }, $normNames);
            $uniqueFirst = array_values(array_unique($firstSegments));
            if (count($uniqueFirst) === 1) {
                $commonRoot = $uniqueFirst[0];
            }
        }

        $stripCommonRoot = $opts['stripCommonRoot'] && $commonRoot !== null;
        $wrapIfFlat = $opts['wrapIfFlat'] && $hasTopLevelFiles;
        $wrapperName = $opts['wrapperName'] ?? pathinfo($zipPath, PATHINFO_FILENAME);

        if ($wrapIfFlat) {
            $dstDir = rtrim($dstDir, '/\\').DIRECTORY_SEPARATOR.$this->normalize_image_name($wrapperName);
            $ensureDir($dstDir);
        }

        // Finalize desiredRel for CRC map now that we know $commonRoot
        foreach ($crcMap as $key => $list) {
            foreach ($list as $idx => $row) {
                $rel = $row['raw'];
                if ($stripCommonRoot && $commonRoot && str_starts_with($rel, $commonRoot.'/')) {
                    $rel = substr($rel, strlen($commonRoot) + 1);
                }

                // Normalize per-component; apply image-only normalization to basename
                $desiredRel = $normalizePathForZipRel($rel, true);

                $crcMap[$key][$idx]['desiredRel'] = $desiredRel;
                unset($crcMap[$key][$idx]['raw']);
            }
        }

        // If any unsupported compression exists, switch to external 7z path for the WHOLE archive.
        if ($unsupportedFound) {
            if (! $sevenZipAvailable()) {
                log_message(' ZIP uses unsupported compression (e.g., LZMA) and 7z is not available.');
                $zip->close();

                return false;
            }

            $tmp = $mkTmpDir('zip_7z_crc_');
            try {
                if (! $sevenZipExtractAll($zipPath, $tmp, $opts['password'])) {
                    $zip->close();

                    return false;
                }

                // Iterate extracted files; match by CRC32b + size; move to desiredRel
                $rii = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($tmp, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::LEAVES_ONLY,
                );

                foreach ($rii as $fs) {
                    if ($fs->isDir()) {
                        continue;
                    }
                    // Optional: skip symlinks produced by 7z
                    if ($opts['skipSymlinks'] && is_link($fs->getPathname())) {
                        continue;
                    }

                    $absPath = $fs->getPathname();

                    // Compute key
                    $size = @filesize($absPath);
                    $crcHex = @hash_file('crc32b', $absPath);
                    if ($crcHex === false) {
                        $crcHex = '';
                    }
                    $crcHex = strtolower(str_pad($crcHex, 8, '0', STR_PAD_LEFT));
                    $key = "{$crcHex}:{$size}";

                    // Default destination if mapping missing: use temp relative path (normalized, image-only on basename)
                    $relFromTmp = ltrim(str_replace('\\', '/', substr($absPath, strlen($tmp))), '/');
                    $fallbackRel = $normalizePathForZipRel($relFromTmp, true);

                    $targetRel = $fallbackRel;
                    $targetMtime = @filemtime($absPath);

                    if (isset($crcMap[$key]) && ! empty($crcMap[$key])) {
                        // Use first unmatched mapping (in case of duplicates)
                        $match = array_shift($crcMap[$key]);
                        $targetRel = $match['desiredRel'] ?? $fallbackRel;
                        if ($opts['preserveMtime'] && isset($match['mtime']) && is_int($match['mtime'])) {
                            $targetMtime = $match['mtime'];
                        }
                    }

                    // Final path
                    $finalPath = $safeJoin($dstDir, $targetRel);
                    $ensureDir(dirname($finalPath));
                    $finalPath = $uniquePath($finalPath);

                    // Capture mtime BEFORE moving
                    $srcMtime = $opts['preserveMtime'] ? $targetMtime : null;

                    // Move (handle cross-device)
                    if (@rename($absPath, $finalPath) === false) {
                        if (@copy($absPath, $finalPath)) {
                            @unlink($absPath);
                        }
                    }

                    @chmod($finalPath, 0664);
                    if ($opts['preserveMtime'] && is_int($srcMtime)) {
                        @touch($finalPath, $srcMtime);
                    }
                }
            } finally {
                // cleanup temp
                $rii2 = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($tmp, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST,
                );
                foreach ($rii2 as $f) {
                    $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
                }
                @rmdir($tmp);
            }

            $zip->close();

            return true;
        }

        // ---------- Normal path (ZipArchive-supported compression) ----------
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);

            // Skip symlinks if requested
            if ($opts['skipSymlinks'] && $isSymlinkStat($stat)) {
                continue;
            }

            // Name decoding
            $displayOrRaw = $haveRaw ? $zip->getNameIndex($i, ZipArchive::FL_ENC_RAW) : $zip->getNameIndex($i);
            if (! is_string($displayOrRaw) || $displayOrRaw === '') {
                continue;
            }
            $nameUtf8 = $haveRaw ? $decodeRawName($displayOrRaw) : $repairDisplayedName($displayOrRaw);
            $nameUtf8 = $normalizeNFC($nameUtf8);
            if ($nameUtf8 === '' || $nameUtf8 === '.' || $nameUtf8 === '..') {
                continue;
            }

            // Root options
            $rel = $nameUtf8;
            if ($stripCommonRoot && $commonRoot && str_starts_with($rel, $commonRoot.'/')) {
                $rel = substr($rel, strlen($commonRoot) + 1);
                if ($rel === '') {
                    continue;
                }
            }

            // Directory?
            if ($isDirStat($stat, $nameUtf8)) {
                $ensureDir($safeJoin($dstDir, rtrim($rel, '/')));

                continue;
            }

            // Normalize per-component and image-only on basename
            $rel = $normalizePathForZipRel($rel, true);

            // Output path
            $outPath = $safeJoin($dstDir, $rel);
            $ensureDir(dirname($outPath));
            $outPath = $uniquePath($outPath);

            // Robust read ladder
            $readOk = false;

            if ($haveStreamIndex) {
                $stream = @$zip->getStreamIndex($i);
                if (is_resource($stream)) {
                    $out = @fopen($outPath, 'wb');
                    if ($out !== false) {
                        while (! feof($stream)) {
                            $buf = fread($stream, 8192);
                            if ($buf === false) {
                                break;
                            }
                            fwrite($out, $buf);
                        }
                        fclose($stream);
                        fclose($out);
                        $readOk = true;
                    } else {
                        @fclose($stream);
                    }
                }
            }
            if (! $readOk) {
                $displayName = $zip->getNameIndex($i);
                if (is_string($displayName) && $displayName !== '') {
                    $streamByName = @$zip->getStream($displayName);
                    if (is_resource($streamByName)) {
                        $out = @fopen($outPath, 'wb');
                        if ($out !== false) {
                            while (! feof($streamByName)) {
                                $buf = fread($streamByName, 8192);
                                if ($buf === false) {
                                    break;
                                }
                                fwrite($out, $buf);
                            }
                            fclose($streamByName);
                            fclose($out);
                            $readOk = true;
                        } else {
                            @fclose($streamByName);
                        }
                    }
                }
            }
            if (! $readOk) {
                $contents = @$zip->getFromIndex($i);
                if ($contents !== false) {
                    @file_put_contents($outPath, $contents);
                    $readOk = true;
                }
            }
            if (! $readOk) {
                $cm = $stat['comp_method'] ?? null;
                $cmName = match ($cm) {
                    0 => 'STORE',
                    8 => 'DEFLATE',
                    9 => 'DEFLATE64',
                    12 => 'BZIP2',
                    14 => 'LZMA',
                    93 => 'ZSTD',
                    95 => 'XZ',
                    98 => 'PPMd',
                    default => 'UNKNOWN('.(is_int($cm) ? $cm : 'null').')',
                };
                log_message(
                    " Unreadable @{$i} comp={$cmName} enc=".($stat['encryption_method'] ?? 0 ?: 'NONE')." name={$nameUtf8}",
                );

                continue;
            }

            @chmod($outPath, 0664);
            if ($opts['preserveMtime'] && $stat && isset($stat['mtime']) && is_int($stat['mtime'])) {
                @touch($outPath, $stat['mtime']);
            }
        }

        $zip->close();

        return true;
    }

    /**
     * 複数ファイルをアップロード
     *
     * @param  array  $files  アップロードされたファイルの配列
     * @param  string  $directory  保存ディレクトリ
     * @param  string  $disk  ストレージディスク
     * @return array アップロード結果の配列
     */
    public function uploadMultiple(
        array $files,
        string $directory = 'uploads',
        string $disk = DISK::BACKEND->value,
    ): array {
        $results = [];
        foreach ($files as $file) {
            if ($file instanceof UploadedFile) {
                $results[] = $this->upload($file, $directory, null, $disk);
            }
        }

        return $results;
    }

    /**
     * ファイルを削除
     *
     * @param  string  $path  ファイルパス
     * @param  string  $disk  ストレージディスク
     * @return bool 削除結果
     */
    public function uploadDelete(string $path, string $disk = DISK::BACKEND->value): bool
    {
        try {
            if (str_starts_with($path, 'db:')) {
                $id = explode('/', substr($path, 3), 2)[0] ?? null;
                if ($id) {
                    return $this->sqliteDelete('tenant_files', 'id', $id) > 0;
                }

                return false;
            }

            return Storage::disk($disk)->delete($path);
        } catch (Exception $e) {
            log_message($e);

            return false;
        }
    }

    /**
     * ファイルの存在確認
     *
     * @param  string  $path  ファイルパス
     * @param  string  $disk  ストレージディスク
     */
    public function uploadExists(string $path, string $disk = DISK::BACKEND->value): bool
    {
        if (str_starts_with($path, 'db:')) {
            $id = explode('/', substr($path, 3), 2)[0] ?? null;
            if ($id) {
                return $this->sqliteExists('tenant_files', 'id', $id);
            }

            return false;
        }

        return Storage::disk($disk)->exists($path);
    }

    /**
     * ユニークなファイル名を生成
     *
     * @param  string  $originalName  オリジナルのファイル名
     * @param  string  $extension  拡張子
     */
    protected function generateFileName(string $originalName, string $extension): string
    {
        $basename = Str::slug(pathinfo($originalName, PATHINFO_FILENAME));

        return $basename.'_'.time().'_'.Str::random(10).'.'.$extension;
    }

    /**
     * ファイルサイズのバリデーション
     *
     * @param  int  $maxSize  最大サイズ（MB）
     */
    public function validateFileSize(UploadedFile $file, int $maxSize): bool
    {
        return $file->getSize() <= $maxSize * 1024 * 1024;
    }

    /**
     * ファイルタイプのバリデーション
     *
     * @param  array  $allowedTypes  許可されるMIMEタイプの配列
     */
    public function validateFileType(UploadedFile $file, array $allowedTypes): bool
    {
        return in_array($file->getMimeType(), $allowedTypes);
    }

    /**
     * Base64形式の画像データを指定ディスクにPNG形式で保存し、保存先のURLまたはパスを返します。
     *
     * @param  string  $base64Image  Base64エンコードされた画像データ
     * @param  string  $path  保存先ディレクトリパス（ディスク内の相対パス）
     * @param  string|null  $filename  保存時のファイル名（拡張子は自動付与）。NULL時はランダム文字列を使用
     * @param  string  $disk  保存先ディスク名（Storageディスク設定のキー）
     * @return string 画像の公開URLまたはストレージ内パス
     *
     * @throws Exception 画像処理またはストレージ保存時に例外が発生した場合
     */
    public function uploadBase64Image($base64Image, $path, $filename = null, $disk = DISK::BACKEND->value)
    {
        try {
            $filename = $this->generateFileName($filename ?: Str::random(20), 'png');
            $manager = $this->getImageManager(); // default driver is gd
            $image = $manager->read($base64Image);

            $disk = Storage::disk($disk);

            $filePath = "{$path}/{$filename}";
            $disk->put($filePath, (string) $image->toPng());

            return method_exists($disk, 'url') ? $disk->url($filePath) : $disk->path($filePath);
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     * アップロードされた画像ファイルを指定サイズにリサイズして保存し、
     * 保存先のURLまたはパスを返します。
     *
     * @param  UploadedFile  $file  アップロードされたファイルインスタンス
     * @param  string  $path  保存先ディレクトリパス（ディスク内の相対パス）
     * @param  int  $width  リサイズ後の幅（px）
     * @param  int|null  $height  リサイズ後の高さ（px）。NULL時はアスペクト比を維持して自動計算
     * @param  string|null  $filename  保存時のファイル名（拡張子は元ファイルから自動付与）。NULL時はランダム文字列を使用
     * @param  string  $disk  保存先ディスク名（Storageディスク設定のキー）
     * @return string 画像の公開URLまたはストレージ内パス
     *
     * @throws Exception 画像処理またはストレージ保存時に例外が発生した場合
     */
    public function uploadResizedImage($file, $path, $width, $height = null, $filename = null, $disk = DISK::BACKEND->value)
    {
        try {
            $filename = $this->generateFileName($filename ?: Str::random(20), $file->getClientOriginalExtension());
            $manager = $this->getImageManager();
            $image = $manager->read($file->getPathname());

            // Resize with aspect ratio
            $image->resize($width, $height);
            $disk = Storage::disk($disk);

            $filePath = "{$path}/{$filename}";
            // Save the image
            $disk->put($filePath, (string) $image->encode());

            return method_exists($disk, 'url') ? $disk->url($filePath) : $disk->path($filePath);
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     * Build CSV validation rules from a model's $csvMapping.
     *
     * Reads each mapping's `db_column` and `validation`. If `unique_active` is true,
     * append a Rule::unique scoped to active rows (del_flag = STATUS_ACTIVE).
     *
     * @param  class-string<Model>  $modelClass
     * @param  int|null  $ignoreId  When updating, ignore this primary key in unique checks.
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    private function getCsvRules(string $modelClass, ?int $ignoreId = null): array
    {
        $model = new $modelClass;
        if (empty($model->csvMapping)) {
            throw new RuntimeException('CSV mapping is not defined');
        }

        $activeValue = defined($modelClass.'::STATUS_ACTIVE') ? $modelClass::STATUS_ACTIVE : 0;

        // Build a small "label by db_column" map from your mapping headers
        // so our custom closure can print Japanese column names.
        $labelByColumn = [];
        foreach ($model->csvMapping as $jpHeader => $cfg) {
            if (! empty($cfg['db_column'])) {
                $labelByColumn[(string) $cfg['db_column']] = (string) $jpHeader;
            }
        }

        $rules = [];

        foreach ($model->csvMapping as $jp => $config) {
            if (! isset($config['db_column'], $config['validation'])) {
                throw new RuntimeException("Invalid mapping for: {$jp}");
            }

            $column = (string) $config['db_column'];

            $base = is_array($config['validation'])
              ? $config['validation']
              : array_filter(explode('|', (string) $config['validation']));

            $final = [];

            foreach ($base as $rule) {
                if (is_string($rule) && str_starts_with($rule, 'enum_name_or_value:')) {
                    $enumClass = substr($rule, strlen('enum_name_or_value:'));

                    // Create a closure rule that accepts either enum NAME or (backed) VALUE/label.
                    $final[] = function ($attribute, $value, $fail) use ($enumClass, $labelByColumn) {
                        if ($value === null || $value === '') {
                            return;
                        } // nullable OK

                        if (! enum_exists($enumClass)) {
                            $fail(($labelByColumn[$attribute] ?? $attribute).' の列挙型が不正です。');

                            return;
                        }

                        $cases = $enumClass::cases();
                        $names = array_map(fn ($c) => $c->name, $cases);
                        $values = array_map(fn ($c) => property_exists($c, 'value') ? (string) $c->value : null, $cases);
                        $values = array_values(array_filter($values)); // drop nulls (unit enums)

                        $allowed = array_unique(array_merge($values));
                        $v = (string) $value;

                        if (! in_array($v, $names, true) && ! in_array($v, $values, true)) {
                            $choices = implode(' / ', $allowed);
                            $colLabel = $labelByColumn[$attribute] ?? $attribute;
                            $fail("{$colLabel} は不正な値です。次から選択してください：{$choices}");
                        }
                    };
                } else {
                    $final[] = $rule;
                }
            }

            // unique_active support
            if (! empty($config['unique_active'])) {
                $unique = Rule::unique($model->getTable(), $column)->where(fn ($q) => $q->where('del_flag', $activeValue));

                if ($ignoreId !== null) {
                    $unique = $unique->ignore($ignoreId, $model->getKeyName());
                }
                $final[] = $unique;
            }

            $rules[$column] = $final;
        }

        return $rules;
    }

    /**
     * CSVヘッダー名からDBカラム名へのマッピングを取得
     *
     * @return array<string, string>
     *
     * @throws RuntimeException
     */
    private function getColumnMapping(string $modelClass): array
    {
        $model = new $modelClass;

        if (empty($model->csvMapping)) {
            throw new Exception(__('lang.csv_mapping_not_defined'));
        }

        return array_combine(
            array_keys($model->csvMapping), // CSVヘッダー名（日本語）
            array_map(
                // DBカラム名
                fn ($config) => $config['db_column'],
                $model->csvMapping,
            ),
        );
    }

    /**
     * Excelパタンを取得
     *
     * @return array<string, string>
     *
     * @throws RuntimeException
     */
    private function getExcelMapping(string $modelClass, string $pattern_name): array
    {
        if (empty($modelClass::$common_pattern)) {
            throw new Exception(__('lang.csv_mapping_not_defined'));
        }

        $patterns = $modelClass::$common_pattern; // decode as array
        if (isset($patterns[$pattern_name]) && ! empty($patterns[$pattern_name])) {
            return $patterns[$pattern_name];
        }
        throw new Exception(__('lang.import_pattern_not_registered'));
    }

    /**
     * バリデーション時に使用するカスタムエラーメッセージを返します。
     *
     * @return array カスタムメッセージの配列
     */
    private function validationCustomMessage()
    {
        $customMessages = [
            'accepted' => __('lang.required_accepted'),
            'active_url' => __('lang.required_active_url'),
            'after' => __('lang.required_after'),
            'after_or_equal' => __('lang.required_after_or_equal'),
            'alpha' => __('lang.required_alpha'),
            'alpha_dash' => __('lang.required_alpha_dash'),
            'alpha_num' => __('lang.required_alpha_num'),
            'array' => __('lang.required_array'),
            'before' => __('lang.required_before'),
            'before_or_equal' => __('lang.required_before_or_equal'),
            'between' => __('lang.required_between'),
            'boolean' => __('lang.required_boolean'),
            'confirmed' => __('lang.required_confirmed'),
            'date' => __('lang.required_date'),
            'date_equals' => __('lang.required_date_equals'),
            'date_format' => __('lang.required_date_format'),
            'different' => __('lang.required_different'),
            'digits' => __('lang.required_digits'),
            'digits_between' => __('lang.required_digits_between'),
            'dimensions' => __('lang.required_dimensions'),
            'distinct' => __('lang.required_distinct'),
            'email' => __('lang.required_email'),
            'ends_with' => __('lang.required_ends_with'),
            'exists' => __('lang.required_exists'),
            'file' => __('lang.required_file'),
            'filled' => __('lang.required_filled'),
            'gt' => __('lang.required_gt'),
            'gte' => __('lang.required_gte'),
            'image' => __('lang.required_image'),
            'in' => __('lang.required_in'),
            'in_array' => __('lang.required_in_array'),
            'integer' => __('lang.required_integer'),
            'ip' => __('lang.required_ip'),
            'ipv4' => __('lang.required_ipv4'),
            'ipv6' => __('lang.required_ipv6'),
            'json' => __('lang.required_json'),
            'lt' => __('lang.required_lt'),
            'lte' => __('lang.required_lte'),
            'max' => __('lang.required_max'),
            'mimes' => __('lang.required_mimes'),
            'mimetypes' => __('lang.required_mimetypes'),
            'min' => __('lang.required_min'),
            'multiple_of' => __('lang.required_multiple_of'),
            'not_in' => __('lang.required_not_in'),
            'not_regex' => __('lang.required_not_regex'),
            'numeric' => __('lang.required_numeric'),
            'present' => __('lang.required_present'),
            'regex' => __('lang.required_regex'),
            'required' => __('lang.required_required'),
            'required_if' => __('lang.required_required_if'),
            'required_unless' => __('lang.required_required_unless'),
            'required_with' => __('lang.required_required_with'),
            'required_with_all' => __('lang.required_required_with_all'),
            'required_without' => __('lang.required_required_without'),
            'required_without_all' => __('lang.required_required_without_all'),
            'same' => __('lang.required_same'),
            'size' => __('lang.required_size'),
            'starts_with' => __('lang.required_starts_with'),
            'string' => __('lang.required_string'),
            'timezone' => __('lang.required_timezone'),
            'unique' => __('lang.required_unique'),
            'uploaded' => __('lang.required_uploaded'),
            'url' => __('lang.required_url'),
            'uuid' => __('lang.required_uuid'),
        ];

        return $customMessages;
    }

    /**
     * Converts a flat array with indexed keys (e.g., 'key[0]') into a nested array structure
     *
     * Example Input:
     * [
     *     'category_name[0]' => '精肉売場',
     *     'category_name[1]' => '生ハム',
     *     'category_store_group[0]' => 'スーパーマーケット西支店',
     *     'image[0]' => '128.jpg',
     *     'product_name' => 'a'
     * ]
     *
     * Example Output:
     * [
     *     'category_name' => ['精肉売場', '生ハム'],
     *     'category_store_group' => ['スーパーマーケット西支店'],
     *     'image' => ['128.jpg'],
     *     'product_name' => 'a'
     * ]
     *
     * @param  array  $flat  The flat array to convert
     * @return array The nested array structure
     */
    public function convertToNestedArray(array $flat): array
    {
        $nested = [];

        foreach ($flat as $key => $value) {
            // Recurse into sub-arrays so "attributes" gets processed too
            if (is_array($value)) {
                $nested[$key] = $this->convertToNestedArray($value);

                continue;
            }

            // Match: key[123]
            if (preg_match('/^([^\[\]]+)\[(\d+)\]$/', $key, $m)) {
                $main = $m[1];
                $idx = (int) $m[2];

                if (! isset($nested[$main]) || ! is_array($nested[$main])) {
                    $nested[$main] = [];
                }
                $nested[$main][$idx] = $value;

                continue;
            }

            // Match: key[]  (append mode)
            if (preg_match('/^([^\[\]]+)\[\]$/', $key, $m)) {
                $main = $m[1];
                if (! isset($nested[$main]) || ! is_array($nested[$main])) {
                    $nested[$main] = [];
                }
                $nested[$main][] = $value;

                continue;
            }

            // Plain key (no brackets). Do not clobber an existing array.
            if (isset($nested[$key]) && is_array($nested[$key])) {
                // Keep the array version; ignore scalar duplicate.
                // If you prefer to keep the scalar under index 0 when empty, swap this for:
                // if ($nested[$key] === []) { $nested[$key][0] = $value; }
                continue;
            }

            $nested[$key] = $value;
        }

        // Sort arrays with all-integer keys; do it recursively.
        array_walk($nested, function (&$sub) {
            if (is_array($sub)) {
                $sub = $this->convertToNestedArray($sub); // ensure deep nesting handled
                if ($sub !== [] && $this->allIntegerKeys($sub)) {
                    ksort($sub, SORT_NUMERIC);
                }
            }
        });

        return $nested;
    }

    /**
     * True if every key in the array is an integer.
     */
    public function allIntegerKeys(array $arr): bool
    {
        foreach (array_keys($arr) as $k) {
            if (! is_int($k)) {
                return false;
            }
        }

        return true;
    }

    // Allowed Extensions in this System
    public function allowedExtensions()
    {
        $allowedExtensions = [
            'pdf',
            'zip',
            'txt',
            'csv',
            'tsv',
            'gif',
            'jpg',
            'jpeg',
            'png',
            'xlsx',
            'xlsm',
            'xls',
            'doc',
            'docx',
            'pptx',
            'ppt',
        ];

        return $allowedExtensions;
    }

    /**
     * 指定ディレクトリ内の全ファイルパス（ベースパスからの相対）を再帰的に取得
     *
     * @param  string  $dir  検索対象のフルパス
     * @return array 相対パスの配列（例: \ascon/imports/product/unzipped/images/1.jpg）
     * @return Exception サポートされない拡張子のファイルが見つかった場合
     */
    public function get_file_list(string $dir): array
    {
        $list = [];

        // 許可する拡張子リスト
        $allowedExtensions = $this->allowedExtensions();

        if (! is_dir($dir) || ! is_readable($dir)) {
            return $list;
        }

        $files = scandir($dir);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $fullPath = rtrim($dir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$file;

            if (is_dir($fullPath)) {
                $list = array_merge($list, $this->get_file_list($fullPath));
            } elseif (is_file($fullPath)) {
                // 拡張子チェック
                $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
                if (! in_array($ext, $allowedExtensions, true)) {
                    throw new Exception("{$file} は登録できないファイルフォーマットのため、アップロードを中止します。");
                }

                // Get relative path from 'ascon' onward
                $normalizedPath = str_replace('\\', '/', $fullPath);
                $startFrom = strpos($normalizedPath, '/'.current_tenant().'/');
                if ($startFrom !== false) {
                    $relativePath = substr($normalizedPath, $startFrom);
                    $list[] = $relativePath;
                }
            }
        }

        return $list;
    }

    /**
     * ローカルファイルパスをLaravel Storageパスに変換
     *
     * @param  string  $localPath  ローカルファイルパス
     * @return array 変換結果
     */
    public function convertToStoragePath(string $localPath): array
    {
        try {
            // ローカルパスからtenants以降の部分を抽出
            if (strpos($localPath, 'storage\tenants\\') !== false) {
                $parts = explode('storage\tenants\\', $localPath);
                $relativePath = $parts[1];
            } elseif (strpos($localPath, 'storage/tenants/') !== false) {
                $parts = explode('storage/tenants/', $localPath);
                $relativePath = $parts[1];
            } else {
                throw new Exception(__('lang.invalid_path_format'));
            }

            // パスの区切り文字を統一（Windowsのバックスラッシュをスラッシュに変換）
            $relativePath = str_replace('\\', '/', $relativePath);

            // テナント名とその後のパスを分離
            $pathParts = explode('/', $relativePath, 2);
            $tenantName = $pathParts[0]; // 'ascon'
            $remainingPath = $pathParts[1] ?? ''; // 'imports/product/unzipped_1744849516'

            // Storage形式のパスを構築
            $storagePath = $remainingPath;

            return [
                'success' => true,
                'disk' => 'tenant',
                'tenant' => $tenantName,
                'storage_path' => $storagePath,
                'full_storage_path' => $tenantName.'/'.$storagePath,
                'original_path' => $localPath,
            ];
        } catch (Exception $e) {
            log_message($e);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'full_storage_path' => '',
                'original_path' => $localPath,
            ];
        }
    }

    public function searchFoldersWithImages(
        string $basePath = '',
        array $imageExtensions = ['jpg', 'jpeg', 'png'],
        string $disk = DISK::BACKEND->value,
        bool $recursive = true,
        bool $includeFileList = false,
        bool $preferMime = false,
    ): array {
        try {
            log_message(" Start searching for images in: {$basePath} (disk: {$disk})");

            $fs = Storage::disk($disk);

            if ($basePath !== '' && ! $fs->exists($basePath)) {
                log_message(" Base path not found: {$basePath}, probing listContents()");
                $probe = collect($fs->listContents($basePath, false));
                if ($probe->isEmpty()) {
                    throw new Exception(__('lang.path_not_found', ['path' => $basePath]));
                }
            }

            $mapFullWidth = static function (string $s): string {
                $replacements = [
                    '．' => '.',
                    '｡' => '.',
                    // '＿' => '_',
                    // '－' => '-',
                    '　' => ' ',
                ];

                return strtr($s, $replacements);
            };
            // Add this helper near the top of the function (after other helpers are fine)
            // Put near your other helpers
            $toUtf8Display = static function (?string $s): string {
                if (! is_string($s) || $s === '') {
                    return (string) $s;
                }

                // (B) Valid-but-wrong UTF-8? Look for Latin-1 artifact patterns (C2xx/C3xx)
                if (mb_check_encoding($s, 'UTF-8')) {
                    if (preg_match('/\xC2[\x80-\xBF]|\xC3[\x80-\xBF]/', $s)) {
                        // Rebuild original single-byte stream, then CP932 -> UTF-8
                        $bytes = @iconv('UTF-8', 'ISO-8859-1//IGNORE', $s);
                        if ($bytes !== false) {
                            $re = @iconv('CP932', 'UTF-8//IGNORE', $bytes);
                            if (is_string($re) && $re !== '' && mb_check_encoding($re, 'UTF-8')) {
                                return $re;
                            }
                        }
                    }
                    // If it looks fine (no replacement char) return as-is
                    if (strpos($s, '�') === false) {
                        return $s;
                    }
                }

                // (A) Not valid UTF-8 or contained replacement char: try legacy decodes
                foreach (['SJIS-win', 'CP932', 'CP51932', 'EUC-JP', 'ISO-2022-JP'] as $enc) {
                    $t = @mb_convert_encoding($s, 'UTF-8', $enc);
                    if (is_string($t) && $t !== '' && mb_check_encoding($t, 'UTF-8')) {
                        return $t;
                    }
                }

                // Last resort: keep original
                return $s;
            };

            $normExt = static function (string $ext) use ($mapFullWidth): string {
                $ext = strtolower(trim($mapFullWidth($ext)));

                return ['jpeg' => 'jpg'][$ext] ?? $ext;
            };

            $extAllow = array_values(array_unique(array_map($normExt, $imageExtensions)));
            log_message(' Allowed extensions: '.implode(', ', $extAllow));

            $isImageByExt = static function (string $path) use ($normExt, $extAllow, $mapFullWidth): bool {
                $name = $mapFullWidth($path);
                $dotPos = strrpos($name, '.');
                $ext = $dotPos !== false ? substr($name, $dotPos + 1) : '';
                $ext = $normExt($ext);

                return $ext !== '' && in_array($ext, $extAllow, true);
            };

            $isImage = static function (string $path) use ($fs, $preferMime, $isImageByExt): bool {
                if ($preferMime) {
                    try {
                        $mime = $fs->mimeType($path);
                        if (is_string($mime) && str_starts_with($mime, 'image/')) {
                            return true;
                        }
                    } catch (Throwable $e) {
                        log_message(" MIME check failed for {$path}: {$e->getMessage()}");
                    }
                }

                return $isImageByExt($path);
            };

            $safeUrl = static function (string $url): string {
                if (preg_match('#^(https?://[^/]+)(/.*)?$#u', $url, $m)) {
                    $host = $m[1];
                    $path = $m[2] ?? '';
                    if ($path === '') {
                        return $host;
                    }
                    $parts = array_map('rawurlencode', array_filter(explode('/', $path), fn ($p) => $p !== ''));

                    return $host.'/'.implode('/', $parts);
                }
                $parts = array_map('rawurlencode', array_filter(explode('/', $url), fn ($p) => $p !== ''));

                return '/'.implode('/', $parts);
            };

            log_message(" Listing contents for: {$basePath}");
            $items = collect($fs->listContents($basePath, $recursive));

            $folders = [];
            foreach ($items as $item) {
                $type = $item['type'] ?? null;
                $rawPath = (string) ($item['path'] ?? '');

                // (optional) extra visibility for debugging:
                // $hex = strtoupper(bin2hex($rawPath));
                // log_message("ITEM RAW: {$rawPath}");
                // log_message("ITEM HEX: {$hex}");
                // log_message('ITEM DISP: ' . $toUtf8Display($rawPath));

                if ($type === 'file') {
                    $dirRaw = ($pos = strrpos($rawPath, '/')) !== false ? substr($rawPath, 0, $pos) : '';
                    $folders[$dirRaw] ??= [
                        'path' => $toUtf8Display($dirRaw), // raw for fs ops
                        'path_display' => $dirRaw, //  for UI/logs
                        'full_path' => $fs->path($dirRaw), // raw absolute
                        'full_path_display' => $toUtf8Display($fs->path($dirRaw)),
                        'url' => $safeUrl($fs->url($dirRaw)), // built from raw
                        'image_count' => 0,
                        'images' => [],
                    ];

                    if ($isImage($rawPath)) {
                        $folders[$dirRaw]['image_count']++;
                        if ($includeFileList) {
                            $url = $safeUrl($fs->url($rawPath)); // raw → url-encoded
                            $size = null;
                            $mtime = null;
                            try {
                                $size = $fs->size($rawPath);
                            } catch (Throwable) {
                            }
                            try {
                                $mtime = $fs->lastModified($rawPath);
                            } catch (Throwable) {
                            }

                            $folders[$dirRaw]['images'][] = [
                                'name' => basename($rawPath),
                                'name_display' => $toUtf8Display(basename($rawPath)),
                                'path' => $toUtf8Display($rawPath), // raw
                                'path_display' => $rawPath, //  display
                                'url' => $url,
                                'size' => $size,
                                'extension' => pathinfo($rawPath, PATHINFO_EXTENSION),
                                'last_modified' => $mtime,
                            ];
                            log_message(' Found image DISP: '.$toUtf8Display($rawPath));
                        }
                    }
                }
            }

            $resultFolders = array_values(array_filter($folders, fn ($f) => ($f['image_count'] ?? 0) > 0));
            log_message(' Found '.count($resultFolders).' folders with images.');
            $utf8_sanitize_recursive = function ($value) use (&$utf8_sanitize_recursive) {
                if (is_string($value)) {
                    return mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
                if (is_array($value)) {
                    foreach ($value as $k => $v) {
                        $value[$k] = $utf8_sanitize_recursive($v);
                    }
                } elseif (is_object($value)) {
                    foreach (get_object_vars($value) as $k => $v) {
                        $value->$k = $utf8_sanitize_recursive($v);
                    }
                }

                return $value;
            };

            // log_message('resultFolders', $resultFolders);
            $data = [
                'success' => true,
                'folders_count' => count($resultFolders),
                'folders' => $includeFileList
                  ? array_map(
                      // if you also want clean names in the file list
                      fn ($f) => [
                          'path' => $f['path'],
                          'full_path' => $f['full_path'],
                          'url' => $f['url'],
                          'image_count' => $f['image_count'],
                          'images' => array_map(
                              fn ($img) => [
                                  // keep raw 'path' for internal use if you rely on it elsewhere;
                                  // add a display-safe one (or replace 'path' if you only use it for UI)
                                  'name' => $img['name'] ?? '',
                                  'path' => $img['path'] ?? '', // or keep raw if needed
                                  'url' => $img['url'] ?? null,
                                  'size' => $img['size'] ?? null,
                                  'extension' => $img['extension'] ?? null,
                                  'last_modified' => $img['last_modified'] ?? null,
                              ],
                              $f['images'] ?? [],
                          ),
                      ],
                      $resultFolders,
                  )
                  : array_map(
                      fn ($f) => [
                          'path' => $f['path'], //  convert here
                          'full_path' => $f['full_path'], // (optional) convert
                          'url' => $f['url'],
                          'image_count' => $f['image_count'],
                      ],
                      $resultFolders,
                  ),
                'disk' => $disk,
                'base_path' => $basePath,
                'recursive' => $recursive,
                'image_extensions' => $extAllow,
            ];

            return $utf8_sanitize_recursive($data);
        } catch (Exception $e) {
            log_message(" Error in searchFoldersWithImages: {$e->getMessage()}");

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'disk' => $disk,
                'base_path' => $basePath,
            ];
        }
    }

    /**
     * ファイルを別のストレージロケーションに移動またはコピー
     *
     * @param  string  $sourcePath  元のファイルパス
     * @param  string  $targetDirectory  移動/コピー先ディレクトリ
     * @param  string|null  $newFilename  新しいファイル名（nullの場合は自動生成）
     * @param  bool  $isCopy  コピーする場合はtrue、移動する場合はfalse
     * @param  bool  $overwrite  既存のファイルを上書きするかどうか
     * @param  string  $sourceDisk  元のストレージディスク
     * @param  string  $targetDisk  移動/コピー先のストレージディスク
     * @return array 処理結果
     */
    public function transferFile(
        string $sourcePath,
        string $targetDir = 'uploads',
        ?string $targetFilename = null, // ← can be null => fall back to basename
        bool $isCopy = true,
        bool $overwrite = false,
        string $sourceDisk = DISK::BACKEND->value,
        string $targetDisk = DISK::BACKEND->value,
    ): array {
        log_message(" transferFile starting: {$sourcePath}");
        try {
            if (! Storage::disk($sourceDisk)->exists($sourcePath)) {
                log_message(" transferFile: Source not found: {$sourcePath}");
                throw new Exception(__('lang.source_file_not_found', ['path' => $sourcePath]));
            }

            $targetDir = trim($targetDir, '/');
            $useSqlite = filter_var(config('tenant.filesystem.use_sqlite_storage'), FILTER_VALIDATE_BOOLEAN);

            // Ensure target directory exists (only if NOT using SQLite)
            if (! $useSqlite && ! Storage::disk($targetDisk)->exists($targetDir)) {
                Storage::disk($targetDisk)->makeDirectory($targetDir);
            }

            // respect provided filename, else use source basename
            $targetFilename = $targetFilename ?: basename($sourcePath);

            // if not overwriting, resolve to a unique filename
            if (! $overwrite) {
                $name = pathinfo($targetFilename, PATHINFO_FILENAME);
                $ext = pathinfo($targetFilename, PATHINFO_EXTENSION);
                $candidate = $targetFilename;
                $i = 1;
                while (Storage::disk($targetDisk)->exists($targetDir.'/'.$candidate)) {
                    $candidate = $name.'_'.$i.($ext ? '.'.$ext : '');
                    $i++;
                }
                $targetFilename = $candidate; // unique
            }

            $targetPath = $targetDir.'/'.$targetFilename;

            $useSqlite = filter_var(config('tenant.filesystem.use_sqlite_storage'), FILTER_VALIDATE_BOOLEAN);
            log_message(' transferFile: useSqlite = '.($useSqlite ? 'true' : 'false'));

            if ($useSqlite === true && $targetDisk === DISK::BACKEND->value) {
                log_message(' transferFile: Saving to SQLite');

                $this->ensureSqliteDatabaseExists('tenant_images');

                $contents = Storage::disk($sourceDisk)->get($sourcePath);
                $mime = Storage::disk($sourceDisk)->mimeType($sourcePath);
                $size = Storage::disk($sourceDisk)->size($sourcePath);

                $id = $this->sqliteInsert('tenant_files', [
                    'tenant_name' => current_tenant(),
                    'filename' => $targetFilename,
                    'original_path' => $targetPath,
                    'mime_type' => $mime,
                    'data' => $contents,
                    'size' => $size,
                    'created_at' => now(),
                ]);

                log_message(' transferFile: Generated SQLite ID = '.$id);

                if (! $isCopy) {
                    Storage::disk($sourceDisk)->delete($sourcePath);
                }

                $targetPath = "db:{$id}/{$targetFilename}";
                $operation = $isCopy ? 'copy_to_db' : 'move_to_db';
            } else {
                log_message(' transferFile: Saving to Disk');
                // actual data transfer
                if ($isCopy) {
                    $stream = Storage::disk($sourceDisk)->readStream($sourcePath);
                    if ($stream === false) {
                        throw new Exception(__('lang.failed_to_read_file', ['path' => $sourcePath]));
                    }
                    $ok = Storage::disk($targetDisk)->put($targetPath, $stream);
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                    if (! $ok) {
                        throw new Exception(__('lang.failed_to_write_file', ['path' => $targetPath]));
                    }
                    $operation = 'copy';
                } else {
                    // cross-disk safe "move": copy then delete
                    $contents = Storage::disk($sourceDisk)->get($sourcePath);
                    $ok = Storage::disk($targetDisk)->put($targetPath, $contents);
                    if (! $ok) {
                        throw new Exception(__('lang.failed_to_write_file', ['path' => $targetPath]));
                    }
                    Storage::disk($sourceDisk)->delete($sourcePath);
                    $operation = 'move';
                }
            }

            // basic meta
            if (str_starts_with($targetPath, 'db:')) {
                $fullUrl = url("tenant/{$targetPath}");
            } else {
                $fullUrl = Storage::disk($targetDisk)->url($targetPath);
                $size = Storage::disk($targetDisk)->size($targetPath);
                $mime = Storage::disk($targetDisk)->mimeType($targetPath);
            }

            // optional image meta
            $imageWidth = $imageHeight = $aspect = null;
            try {
                $localPath = Storage::disk($targetDisk)->path($targetPath);
                if (is_file($localPath)) {
                    [$w, $h] = @getimagesize($localPath) ?: [null, null];
                    $imageWidth = $w;
                    $imageHeight = $h;
                    $aspect = $w && $h ? round($w / $h, 2) : null;
                }
            } catch (Throwable $ignore) {
            }

            $result = [
                'success' => true,
                'operation' => $operation,
                'source_path' => $sourcePath,
                'target_path' => $targetPath,
                'full_path' => $fullUrl,
                'filename' => basename($targetPath),
                'original_name' => basename($sourcePath),
                'mime_type' => $mime ?? null,
                'size' => $size ?? 0,
                'extension' => pathinfo($targetPath, PATHINFO_EXTENSION),
                'source_disk' => $sourceDisk,
                'target_disk' => $targetDisk,
                'overwritten' => $overwrite, // true only if you asked to overwrite
                'is_image' => str_starts_with((string) ($mime ?? ''), 'image/'),
                'image_width' => $imageWidth,
                'image_height' => $imageHeight,
                'image_dimensions' => $imageWidth && $imageHeight ? "{$imageWidth}x{$imageHeight}" : null,
                'aspect_ratio' => $aspect,
            ];
            log_message(' transferFile finished: ', $result);

            return $result;
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            $trace = $e->getTraceAsString();
            log_message(' transferFile EXCEPTION: '.$msg);
            log_message(' transferFile TRACE: '.$trace);

            $dbPath = config('database.connections.tenant_images.database');
            log_message(' transferFile: DB Path = '.$dbPath.' (Exists: '.(file_exists($dbPath) ? 'Yes' : 'No').', Writable: '.(is_writable($dbPath) ? 'Yes' : 'No').')');

            $error_result = [
                'success' => false,
                'operation' => $isCopy ? 'copy' : 'move',
                'error' => $msg,
                'trace' => $trace,
                'source_path' => $sourcePath,
                'target_dir' => $targetDir,
                'target_disk' => $targetDisk,
            ];
            log_message(' transferFile FAILED: ', $error_result);

            return $error_result;
        }
    }

    /**
     * Generate a unique filename within a directory.
     */
    protected function getUniqueFilename(string $dir, string $filename): string
    {
        $name = pathinfo($filename, PATHINFO_FILENAME);
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        $candidate = $filename;
        $i = 1;

        while (file_exists($dir.DIRECTORY_SEPARATOR.$candidate)) {
            $candidate = $name.'_'.$i.($ext ? '.'.$ext : '');
            $i++;
        }

        return $candidate;
    }

    /**
     * Detect MIME type (fallback-safe).
     */
    protected function detectMime(string $path): ?string
    {
        if (function_exists('finfo_open')) {
            $f = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $f ? finfo_file($f, $path) : null;
            if ($f) {
                finfo_close($f);
            }

            return $mime ?: null;
        }

        return null;
    }

    /**
     * MIMEタイプが画像かどうかを判定
     *
     * @param  string  $mimeType  MIMEタイプ
     * @return bool 画像の場合はtrue
     */
    private function isImageMimeType(string $mimeType): bool
    {
        $imageMimeTypes = [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/bmp',
            'image/svg+xml',
            'image/webp',
            'image/tiff',
            'image/x-icon',
        ];

        return in_array($mimeType, $imageMimeTypes);
    }

    /**
     * 画像のサイズ（幅と高さ）を取得
     *
     * @param  string  $disk  ストレージディスク
     * @param  string  $path  ファイルパス
     * @return array|null 画像サイズ情報（幅、高さ、アスペクト比）
     */
    private function getImageDimensions(string $disk, string $path): ?array
    {
        try {
            // ファイルの実際のパスを取得
            $realPath = Storage::disk($disk)->path($path);

            // getimagesizeを使用して画像サイズを取得
            if (file_exists($realPath)) {
                $imageSize = getimagesize($realPath);
                if ($imageSize) {
                    $width = $imageSize[0];
                    $height = $imageSize[1];
                    $aspectRatio = $width > 0 && $height > 0 ? round($width / $height, 2) : 0;

                    return [
                        'width' => $width,
                        'height' => $height,
                        'aspect_ratio' => $aspectRatio,
                    ];
                }
            }

            // ストリームからの読み込みを試みる（S3などのリモートストレージの場合）
            $tempFile = tempnam(sys_get_temp_dir(), 'img_');
            file_put_contents($tempFile, Storage::disk($disk)->get($path));

            $imageSize = getimagesize($tempFile);
            unlink($tempFile); // 一時ファイルを削除

            if ($imageSize) {
                $width = $imageSize[0];
                $height = $imageSize[1];
                $aspectRatio = $width > 0 && $height > 0 ? round($width / $height, 2) : 0;

                return [
                    'width' => $width,
                    'height' => $height,
                    'aspect_ratio' => $aspectRatio,
                ];
            }

            return null;
        } catch (Exception $e) {
            // エラーが発生した場合はnullを返す
            return null;
        }
    }

    /**
     * MIMEタイプから拡張子を取得
     *
     * @param  string  $mimeType  MIMEタイプ
     * @return string 拡張子
     */
    private function getExtensionFromMimeType(string $mimeType): string
    {
        $map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/bmp' => 'bmp',
            'image/svg+xml' => 'svg',
            'image/webp' => 'webp',
            'image/tiff' => 'tiff',
            'image/x-icon' => 'ico',
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'text/plain' => 'txt',
            'text/csv' => 'csv',
            'application/json' => 'json',
            'application/xml' => 'xml',
            'text/html' => 'html',
            // 必要に応じて追加
        ];

        return $map[$mimeType] ?? '';
    }

    /**
     * ディレクトリ内のすべてのファイルを別のディレクトリにコピーまたは移動
     *
     * @param  string  $sourceDir  ソースディレクトリ
     * @param  string  $targetDir  ターゲットディレクトリ
     * @param  bool  $isCopy  コピーする場合はtrue、移動する場合はfalse
     * @param  bool  $overwrite  既存ファイルを上書きするかどうか
     * @param  string  $sourceDisk  ソースディスク
     * @param  string  $targetDisk  ターゲットディスク
     * @return array 結果
     */
    public function transferDirectory(
        string $sourceDir,
        string $targetDir,
        bool $isCopy = true,
        bool $overwrite = false,
        string $sourceDisk = DISK::BACKEND->value,
        string $targetDisk = DISK::BACKEND->value,
    ): array {
        try {
            // ディレクトリの存在確認
            if (! Storage::disk($sourceDisk)->exists($sourceDir)) {
                throw new Exception(__('lang.source_directory_not_found', ['path' => $sourceDir]));
            }

            if (! Storage::disk($sourceDisk)->directoryExists($sourceDir)) {
                throw new Exception(__('lang.path_is_not_directory', ['path' => $sourceDir]));
            }

            // ディレクトリ内のファイル一覧を取得
            $files = Storage::disk($sourceDisk)->files($sourceDir);

            if (empty($files)) {
                return [
                    'success' => true,
                    'operation' => $isCopy ? 'copy_directory' : 'move_directory',
                    'message' => __('lang.no_files_in_directory'),
                    'source_directory' => $sourceDir,
                    'target_directory' => $targetDir,
                    'transferred_files' => 0,
                    'failed_files' => 0,
                ];
            }

            $results = [
                'success' => true,
                'transferred_files' => [],
                'failed_files' => [],
            ];

            foreach ($files as $file) {
                // ファイル名を取得
                $filename = basename($file);

                // ファイルを転送
                $transferResult = $this->transferFile(
                    $file,
                    $targetDir,
                    $filename,
                    $isCopy,
                    $overwrite,
                    $sourceDisk,
                    $targetDisk,
                );

                if ($transferResult['success']) {
                    $results['transferred_files'][] = $transferResult;
                } else {
                    $results['failed_files'][] = $transferResult;
                }
            }

            $results['total_files'] = count($files);
            $results['successful_transfers'] = count($results['transferred_files']);
            $results['failed_transfers'] = count($results['failed_files']);
            $results['source_directory'] = $sourceDir;
            $results['target_directory'] = $targetDir;
            $results['operation'] = $isCopy ? 'copy_directory' : 'move_directory';

            return $results;
        } catch (Exception $e) {
            return [
                'success' => false,
                'operation' => $isCopy ? 'copy_directory' : 'move_directory',
                'error' => $e->getMessage(),
                'source_directory' => $sourceDir,
                'target_directory' => $targetDir,
            ];
        }
    }

    /**
     * ディレクトリを簡単に削除
     *
     * @param  string  $directory  削除するディレクトリパス
     * @param  string  $disk  ストレージディスク
     * @return bool 削除成功かどうか
     */
    public function deleteDirectory(string $directory, string $disk = DISK::BACKEND->value): bool
    {
        return Storage::disk($disk)->deleteDirectory($directory);
    }

    /**
     * テナント固有の言語ファイルとデフォルト構造をマージして返す関数。
     *
     * 指定されたテナントの言語フォルダおよび `ja.json` ファイルの存在を確認し、
     * 存在する場合は読み込んで既存データを取得する。
     * デフォルトの項目構造とマージし、不足しているキーを補完する。
     *
     * @param  string  $domain  テナントのドメイン名。
     * @return array マージ済みの言語データと、クライアント固有ファイルかどうかのフラグを含む配列。
     */
    public function getClientBackSpecificLangs(string $domain): array
    {
        // 1) Disk & paths
        $disk = Storage::disk(DISK::SETTING->value);
        $basePath = rtrim($domain, '/').'/';
        $langsDir = $basePath.'langs/';
        $jsonPath = $langsDir.'ja.json';

        // 2) Ensure the langs directory exists
        if (! $disk->exists($langsDir)) {
            $disk->makeDirectory($langsDir);
        }

        // 3) Prepare default definitions
        $dataJson = [
          
        ];

        // 4) Load existing file if present
        $existingData = [];
        $clientFile = false;
        if ($disk->exists($jsonPath)) {
            try {
                $content = $disk->get($jsonPath);
                $decoded = json_decode($content, true);
                $existingData = is_array($decoded) ? $decoded : [];
                $clientFile = count($existingData) > 0;
            } catch (Exception $e) {
                // If the file is unreadable or invalid JSON, ignore and fall back to defaults
                $existingData = [];
                $clientFile = false;
            }
        }

        // 5) Merge defaults with any existing values
        foreach ($dataJson as $section => $items) {
            if (! isset($existingData[$section]) || ! is_array($existingData[$section])) {
                $existingData[$section] = [];
            }
            foreach ($items as $key => $value) {
                if (! array_key_exists($key, $existingData[$section])) {
                    $existingData[$section][$key] = $value;
                }
            }
        }

        // 6) Indicate whether a client file was loaded
        $existingData['client_file'] = $clientFile;

        return $existingData;
    }

    /**
     * テナント用のデフォルト日本語言語ファイル（ja.json）をバックエンドとフロントエンドに作成・保存する関数。
     *
     * 注文・商品・店舗・外部注文の項目に対して、定数に基づいたデフォルトの構造を作成し、
     * バックエンドおよびフロントエンドの `langs` ディレクトリに JSON ファイルとして保存する。
     *
     * @param  string  $domain  テナントのドメイン名。
     * @return void
     */
    public function makeLangs($domain)
    {
        $data_json = [];
        $tenantSettingPath = $domain.'/langs';
        $this->saveJson('ja.json', $data_json, $tenantSettingPath, DISK::SETTING->value);
        $this->saveJson('ja.json', $data_json, $tenantSettingPath, DISK::FRONTEND->value);
    }

    /**
     * トランザクション内で新しいバッチログエントリを作成します。
     *
     * @param  int  $dataId  関連レコードのID
     * @param  string  $logType  ログの種類・カテゴリ
     * @param  string  $message  メッセージ内容
     * @param  string  $targetTable  ログが関連するテーブル名
     * @param  int|null  $userId  実行ユーザーのID（認証済みユーザー、またはシステムユーザーがデフォルト）
     * @param  bool  $markFlag  マークフラグ（デフォルトは false）
     * @param  bool  $delFlag  削除フラグ（デフォルトは false）
     * @return int 作成されたログエントリのID
     */
    public static function add_log(
        int $dataId,
        string $logType,
        string $message,
        string $targetTable,
        ?int $userId = null,
        bool $markFlag = false,
        bool $delFlag = false,
    ) {
        DB::beginTransaction();
        $log = new BatchLog;
        $log->data_id = $dataId;
        $log->log_type = $logType;
        $log->message = $message;
        $log->target_table = $targetTable;
        $log->user_id = $userId;
        $log->mark_flag = $markFlag;
        $log->del_flag = $delFlag;
        $log->save();
        DB::commit();

        return $log->log_id;
    }

    /**
     * Save arbitrary content to file (overwrite)
     *
     * @param  string  $filename
     * @return string
     */
    public function saveFile(string $directory, string $content, string $disk = DISK::BACKEND->value)
    {
        $success = Storage::disk($disk)->put($directory, $content);

        return Storage::disk($disk)->path($directory);
    }

    /**
     * Delete file content (empty the file)
     *
     * @param  string  $filename
     * @param  string  $directory
     */
    public function deleteFileContent(string $path = 'settings', string $disk = DISK::BACKEND->value): bool
    {
        // Overwrite with empty string
        return Storage::disk($disk)->put($path, '');
    }

    /**
     * Append content to existing file
     */
    public function appendFileContent(
        string $filename,
        string $contentToAdd,
        string $directory = 'settings',
        string $disk = DISK::BACKEND->value,
    ): bool {
        $path = $this->getPath($directory, $filename);

        if (! Storage::disk($disk)->exists($path)) {
            // If file does not exist, create it with content
            return Storage::disk($disk)->put($path, $contentToAdd);
        }

        // Read current content
        $currentContent = Storage::disk($disk)->get($path);

        // Append new content
        $newContent = $currentContent.$contentToAdd;

        // Save back
        return Storage::disk($disk)->put($path, $newContent);
    }

    /**
     * 複数のディスクからファイルを取得し、ZIPアーカイブを作成する。
     *
     * @param  string[]  $filePaths  ファイルのパスの配列。各パスは対応するディスク上のファイルを指す。
     * @param  string[]  $disks  各ファイルパスに対応するディスクの配列。`$filePaths`の順序と一致する必要がある。
     * @param  string  $zipName  作成するZIPファイルの名前。
     * @return string|false The path to the created ZIP file on success, or false on failure.
     *
     * @throws InvalidArgumentException `$filePaths`と`$disks`の配列の長さが一致しない場合にスローされる。
     */
    public function createZip(array $filePaths, array $disks, string $zipName)
    {
        if (count($filePaths) !== count($disks)) {
            throw new InvalidArgumentException('ファイルパスとディスクの数は一致している必要があります。');
        }

        if (empty($filePaths)) {
            log_message('ZIP作成対象のファイルが指定されていません。');

            return false;
        }

        // ZipArchiveインスタンスの初期化
        $zip = new ZipArchive;
        $tempPath = storage_path('app/temp_'.uniqid().'.zip');

        // ZIPファイルの作成
        if ($zip->open($tempPath, ZipArchive::CREATE) !== true) {
            log_message('ZIPファイルの作成に失敗しました: '.$tempPath);

            return false;
        }

        $addedCount = 0;
        // 各ファイルをZIPアーカイブに追加
        foreach ($filePaths as $index => $filePath) {
            $disk = $disks[$index];

            // DB-stored files (db:{id}/{filename}) — product images/dl_file may be in tenant_files
            if (str_starts_with((string) $filePath, 'db:')) {
                $parts = explode('/', substr($filePath, 3), 2);
                $id = $parts[0] ?? null;
                $filename = $parts[1] ?? 'file';
                if ($id !== null && $id !== '') {
                    try {
                        $file = DB::connection('tenant_images')->table('tenant_files')->where('id', $id)->first();
                        if ($file && isset($file->data) && $file->data !== '' && $file->data !== null) {
                            $relativePath = 'exports/'.basename($filename);
                            if ($zip->addFromString($relativePath, $file->data)) {
                                $addedCount++;
                            }
                        } else {
                            log_message('DB file empty or not found: db:'.$id);
                        }
                    } catch (Throwable $e) {
                        log_message('DB file load failed: db:'.$id.' - '.$e->getMessage());
                    }
                }

                continue;
            }

            // Ensure the file exists on the specified disk
            if (Storage::disk($disk)->exists($filePath)) {
                $fileContent = Storage::disk($disk)->get($filePath);

                // Determine the folder path within the ZIP archive
                $folderPath = basename(dirname($filePath));
                $relativePath = $folderPath.'/'.basename($filePath);

                // Add the file to the ZIP archive, preserving the folder structure
                if ($zip->addFromString($relativePath, $fileContent)) {
                    $addedCount++;
                }
            } else {
                log_message('File not found: '.$filePath.' on disk: '.$disk);
            }
        }

        if ($addedCount === 0) {
            log_message('ZIPアーカイブに追加できるファイルがありませんでした。');
            $zip->close(); // Close to clean up resource, though file won't be created
            @unlink($tempPath);

            return false;
        }

        // ZIPアーカイブのクローズ
        if ($zip->close() !== true) {
            log_message('ZIPファイルの保存（クローズ）に失敗しました: '.$tempPath);
            if (file_exists($tempPath)) {
                @unlink($tempPath);
            }

            return false;
        }

        if (! file_exists($tempPath)) {
            log_message('ZIPファイルが生成されませんでした (空の可能性があります): '.$tempPath);

            return false;
        }

        // ZIPファイルを指定したディスクに保存
        $zipStoragePath = 'zips/'.$zipName;
        try {
            Storage::disk('local')->put($zipStoragePath, file_get_contents($tempPath));
        } catch (Exception $e) {
            log_message('ZIPファイルの移動/保存に失敗しました: '.$e->getMessage());
            @unlink($tempPath);

            return false;
        }

        // 一時ファイルの削除
        @unlink($tempPath);

        return $zipStoragePath;
    }

    /**
     * Normalize Japanese or mixed-language image filenames into a safe, consistent ASCII form.
     *
     * This method performs comprehensive normalization for filenames that may contain
     * Japanese full-width characters, control symbols, or OS-restricted characters.
     * It ensures cross-platform compatibility (Windows/macOS/Linux) and consistent
     * storage within the application or filesystem.
     *
     * Normalization steps:
     *  - Removes zero-width, BOM, and control characters.
     *  - Converts Unicode to NFC form to unify composed/decomposed variants.
     *  - Converts full-width (全角) ASCII, spaces, and kana to half-width (半角).
     *  - Maps common Japanese/typographic variants (e.g. ＆ → &, － → -, ～ → ~).
     *  - Sanitizes path separators and reserved filesystem characters.
     *  - Trims surrounding spaces, including full-width spaces (　).
     *
     * Example:
     * ```php
     * normalize_image_name('運動会＆遠足_A3ol.jpg'); // "運動会&遠足_A3ol.jpg"
     * normalize_image_name('Ａ３ポスター－Ｂ.png');   // "A3ポスター-B.png"
     * ```
     *
     * @param  string  $s  The original filename or image name.
     * @return string The normalized, ASCII-safe filename.
     */
    public function normalize_image_name(string $s): string
    {
        // Remove zero-width, BOM, and control characters
        $s = preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $s);
        $s = preg_replace('/[\x00-\x1F\x7F-\x9F]/u', '', $s);

        // Normalize to NFC (unify composed/decomposed Unicode)
        if (class_exists(\Normalizer::class)) {
            $n = \Normalizer::normalize($s, \Normalizer::FORM_C);
            if ($n !== false) {
                $s = $n;
            }
        }

        // Convert full-width → half-width (ASCII, spaces, kana, voicing marks)
        $s = mb_convert_kana($s, 'asKV', 'UTF-8');

        // Replace visually similar full-width/variant symbols with ASCII equivalents
        // (Ensures 運動会＆遠足_A3ol and 運動会&遠足_A3ol become identical)
        $s = strtr($s, [
            // Common full-width punctuation and ASCII symbols
            '＆' => '&',
            '﹠' => '&',
            '＠' => '@',
            '＃' => '#',
            '＊' => '*',
            '＄' => '$',
            '％' => '%',
            '＋' => '+',
            // '－' => '-',
            // '―' => '-',
            // 'ー' => '-',
            // '‐' => '-',
            // '−' => '-',
            '＝' => '=',
            '～' => '~',
            '〜' => '~',
            '＾' => '^',
            '＿' => '_',
            '｀' => '`',
            '｜' => '|',
            '／' => '/',
            '＼' => '\\',
            '＜' => '<',
            '＞' => '>',
            '≦' => '<=',
            '≧' => '>=',
            '（' => '(',
            '）' => ')',
            '｛' => '{',
            '｝' => '}',
            '［' => '[',
            '］' => ']',
            '「' => '[',
            '」' => ']',
            '『' => '[',
            '』' => ']',
            '【' => '[',
            '】' => ']',
            '＜' => '<',
            '＞' => '>',
            '≪' => '<<',
            '≫' => '>>',

            // Dots, commas, colons, semicolons, ellipsis
            '，' => ',',
            '．' => '.',
            '、' => ',',
            '。' => '.',
            '：' => ':',
            '；' => ';',
            '…' => '...',
            '‥' => '..',

            // Quotes (various Japanese/typographic forms)
            '“' => '"',
            '”' => '"',
            '‟' => '"',
            '〝' => '"',
            '〞' => '"',
            '‘' => "'",
            '’' => "'",
            '‚' => "'",
            '‛' => "'",
            '＇' => "'",
            '＂' => '"',

            // Exclamation and question
            '！' => '!',
            '？' => '?',
            '‼' => '!!',
            '⁉' => '!?',
            '⁈' => '?!',

            // Spaces
            '　' => ' ',
            ' ' => ' ',
            ' ' => ' ',

            // Arrows
            '→' => '->',
            '←' => '<-',
            '↔' => '<->',
            '⇒' => '=>',
            '⇔' => '<=>',

            // Currency
            '￥' => '\\',
            '￦' => '₩',
            '￠' => '¢',
            '￡' => '£',
            '€' => 'EUR',
            '＄' => '$',

            // Misc math and logic symbols
            '＋' => '+',
            '÷' => '/',
            '×' => 'x',
            '±' => '+-',
            '∓' => '-+',
            '√' => 'sqrt',
            '∑' => 'sum',
            '∈' => 'in',
            '∞' => 'inf',
            '∅' => 'null',

            // Others commonly seen in Japanese text
            // '・' => '-',
            '※' => '',
            '〜' => '~',
            '～' => '~',
            '〰' => '~',
            '°' => 'deg',
            '℃' => 'C',
            '℉' => 'F',
        ]);
        // Remove emojis and pictographs
        $s = preg_replace('/[\x{1F000}-\x{1FAFF}\x{1F300}-\x{1F6FF}\x{1F900}-\x{1F9FF}\x{2600}-\x{27BF}]/u', '', $s);

        // Normalize path separator
        $s = str_replace('\\', '/', $s);

        // Replace disallowed characters (Windows/macOS-safe)
        $s = preg_replace('/[:*?"<>|]/u', '_', $s);

        // Trim surrounding spaces (including Japanese full-width)
        $s = preg_replace('/^[\h\p{Zs}　]+|[\h\p{Zs}　]+$/u', '', $s);

        return $s;
    }
}
