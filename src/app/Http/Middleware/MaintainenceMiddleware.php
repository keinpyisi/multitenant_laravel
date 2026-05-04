<?php

namespace App\Http\Middleware;

use App\Enums\ACCESS;
use App\Enums\DISK;
use App\Http\Inputs\Admin\MaitainenceInput;
use App\Http\Traits\UtalityTraits;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Maintenance middleware (global + tenant).
 * - Global: admins/files/_settings/maintenance.json
 * - Tenant: {tenant}/files/_settings/maintenance.json
 */
class MaintainenceMiddleware
{
    use UtalityTraits;

    public function handle(Request $request, Closure $next): Response
    {
        // 1) Global maintenance
        if ($config = $this->checkGlobal($request)) {
            $input = MaitainenceInput::fromMiddlewareConfig($config);

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(
                    [
                        'message' => 'The application is in maintenance mode',
                        'config' => $input->toArray(),
                    ],
                    503,
                );
            }

            return response()->view('admin.layouts.maintainence', ['config' => $input], 503);
        }

        // 2) Tenant maintenance
        if ($config = $this->checkTenant($request)) {
            $input = MaitainenceInput::fromMiddlewareConfig($config);

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(
                    [
                        'message' => 'The tenant is in maintenance mode',
                        'config' => [
                            'maintenance_period' => $input->toArray()['maintenance_term'] ?? null,
                            'message' => strip_tags($input->text ?? 'System is under maintenance'),
                        ],
                    ],
                    503,
                );
            }

            return response()->view('admin.layouts.maintainence', ['config' => $input], 503);
        }

        return $next($request);
    }

    /** -------------------- Global -------------------- */
    private function checkGlobal(Request $request): array|false
    {
        $path = 'admins/files/_settings/maintenance.json';
        if (! Storage::disk(DISK::BACKEND->value)->exists($path)) {
            return false;
        }

        $tenantArgs = null; // Global doesn't have a specific tenant slug usually, or use 'admin'
        $config = $this->getJsonCachedDataHelper($path, 'admin'); // specialized helper or use trait method if available
        if ($config === null) {
            return false;
        }

        // 正規化
        $status = $this->normalizeStatus($config);
        $term = $this->normalizeTerm($config['maintenance_term'] ?? null);
        $allowIps = $this->normalizeIps($config['allow_ip'] ?? []);

        // 状態判定
        if (! $this->isMaintenanceActive($status, $term)) {
            return false;
        }

        // front/back のターゲット判定（URLの最初のセグメントを比較）
        $firstSeg = explode('/', $request->path())[0] ?? '';
        $frontEntry = $config['front_site'] ?? 'frontend';
        $backEntry = $config['back_site'] ?? 'backend';

        $isTarget = $firstSeg === $backEntry || $firstSeg === $frontEntry;

        if (! $isTarget) {
            return false;
        }

        // IP許可
        if ($this->isIpAllowed($request->ip(), $allowIps)) {
            return false;
        }

        // メッセージ
        $message = $firstSeg === $backEntry ? $config['back_main_message'] ?? '' : $config['front_main_message'] ?? '';

        $config['maintenance'] = $status;
        $config['maintenance_term'] = $term;
        $config['text'] = $this->formatMaintenanceMessage($message, $term);

        return $config;
    }

    /** -------------------- Tenant -------------------- */
    private function checkTenant(Request $request): array|false
    {
        [$tenantSlug, $isBackend] = $this->resolveTenantFromPath($request->path());
        if (! $tenantSlug) {
            return false;
        }

        $path = "{$tenantSlug}/files/_settings/maintenance.json";
        if (! Storage::disk(DISK::BACKEND->value)->exists($path)) {
            return false;
        }

        // $path is relative path for storage
        // But getJsonCachedData takes (filename, dir, disk, ttl, tenant)
        // path was "{$tenantSlug}/files/_settings/maintenance.json"
        // So dir = "{$tenantSlug}/files/_settings", filename = "maintenance.json"

        $dir = "{$tenantSlug}/files/_settings";
        $file = 'maintenance.json';

        $config = $this->getJsonCachedData($file, $dir, DISK::BACKEND->value, 15552000, $tenantSlug);

        if ($config === null) {
            return false;
        }

        // 正規化
        $status = $this->normalizeStatus($config);
        $term = $this->normalizeTerm($config['maintenance_term'] ?? null);
        $allowIps = $this->normalizeIps($config['allow_ip'] ?? []);

        if (! $this->isMaintenanceActive($status, $term)) {
            return false;
        }

        // 対象サイト（backend / frontend）の指定がある場合は尊重
        $targetFrontend = ! empty($config['front_site']);
        $targetBackend = ! empty($config['back_site']);
        if (($isBackend && ! $targetBackend) || (! $isBackend && ! $targetFrontend)) {
            return false;
        }

        // IP許可
        if ($this->isIpAllowed($request->ip(), $allowIps)) {
            return false;
        }

        $message = $isBackend ? $config['back_main_message'] ?? '' : $config['front_main_message'] ?? '';

        $config['tenant_name'] = $tenantSlug;
        $config['is_backend'] = $isBackend;
        $config['maintenance'] = $status;
        $config['maintenance_term'] = $term;
        $config['text'] = $this->formatMaintenanceMessage($message, $term);

        return $config;
    }

    /** -------------------- Helpers -------------------- */
    private function resolveTenantFromPath(string $path): array
    {
        $seg = explode('/', trim($path, '/'));
        $tenant = null;
        $isBackend = false;

        if (! empty($seg)) {
            // api/backend/{tenant}/...
            if (($seg[0] ?? null) === 'api' && ($seg[1] ?? null) === ACCESS::BACKEND->value && isset($seg[2])) {
                $tenant = $seg[2];
                $isBackend = true;
            }
            // backend/{tenant}/...
            elseif (($seg[0] ?? null) === ACCESS::BACKEND->value && isset($seg[1])) {
                $tenant = $seg[1];
                $isBackend = true;
            }
            // {tenant}/...
            else {
                $tenant = $seg[0];
            }
        }

        // システムルートは除外
        if (in_array($tenant, ['api', ACCESS::BACKEND->value], true)) {
            return [null, false];
        }

        return [$tenant, $isBackend];
    }

    private function safeReadJson(string $path): array|false
    {
        try {
            $raw = Storage::disk(DISK::BACKEND->value)->get($path);
            $data = json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                Log::error('Maintenance JSON decode error: '.json_last_error_msg());

                return false;
            }

            return is_array($data) ? $data : false;
        } catch (\Throwable $e) {
            Log::error('Maintenance read error: '.$e->getMessage());

            return false;
        }
    }

    /**
     * 受け取り値のゆれを吸収:
     * - maintenance / maintenance_0 / status など
     * 返り値: 'on' | 'off' | 'scheduled'
     */
    private function normalizeStatus(array $config): string
    {
        $val = $config['maintenance'] ?? ($config['maintenance_0'] ?? ($config['status'] ?? 'off'));
        $val = strtolower((string) $val);

        return match ($val) {
            'on', 'true', '1' => 'on',
            'scheduled', 'schedule' => 'scheduled',
            default => 'off',
        };
    }

    /**
     * 期間キーの正規化:
     * - maintanance_term_start / maintenance_term_start / start
     * - maintanance_term_end   / maintenance_term_end   / end
     * 返り値: ['start' => 'Y-m-d H:i:s'|null, 'end' => 'Y-m-d H:i:s'|null]
     */
    private function normalizeTerm(?array $term): array
    {
        $term = $term ?? [];
        $start = $term['start'] ?? ($term['maintanance_term_start'] ?? ($term['maintenance_term_start'] ?? null));

        $end = $term['end'] ?? ($term['maintanance_term_end'] ?? ($term['maintenance_term_end'] ?? null));

        return [
            'start' => $this->normalizeDateString($start),
            'end' => $this->normalizeDateString($end),
        ];
    }

    private function normalizeDateString(?string $s): ?string
    {
        if (! $s) {
            return null;
        }
        // 受け取りが "2025-09-01 12:00:00" 想定。失敗時は null。
        try {
            return Carbon::createFromFormat('Y-m-d H:i:s', $s)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            try {
                return Carbon::parse($s)->format('Y-m-d H:i:s');
            } catch (\Throwable) {
                return null;
            }
        }
    }

    private function normalizeIps(mixed $ips): array
    {
        if (is_string($ips)) {
            $ips = [$ips];
        }

        return array_values(array_filter((array) $ips, fn ($v) => is_string($v) && $v !== ''));
    }

    private function isMaintenanceActive(string $status, array $term): bool
    {
        if ($status === 'on') {
            return true;
        }
        if ($status === 'scheduled') {
            return $this->isInMaintenancePeriod($term);
        }

        return false;
    }

    private function isInMaintenancePeriod(array $term): bool
    {
        $start = $term['start'] ?? null;
        $end = $term['end'] ?? null;
        if (! $start || ! $end) {
            return false;
        }

        $now = Carbon::now();
        $s = Carbon::createFromFormat('Y-m-d H:i:s', $start);
        $e = Carbon::createFromFormat('Y-m-d H:i:s', $end);

        return $now->between($s, $e);
    }

    /**
     * 許可IPなら true（=メンテ除外）
     */
    private function isIpAllowed(string $ip, array $allowIps): bool
    {
        if (empty($allowIps)) {
            return false;
        }

        foreach ($allowIps as $allowed) {
            $allowed = trim($allowed);
            if ($allowed === '') {
                continue;
            }

            // 1⃣ Exact match (single IP)
            if (filter_var($allowed, FILTER_VALIDATE_IP) && $ip === $allowed) {
                return true;
            }

            // 2⃣ CIDR range match (e.g. 192.168.1.0/24)
            if (str_contains($allowed, '/')) {
                [$subnet, $mask] = explode('/', $allowed, 2);
                if (! filter_var($subnet, FILTER_VALIDATE_IP) || ! is_numeric($mask)) {
                    continue;
                }

                // Convert IPs to long integers
                $ipLong = ip2long($ip);
                $subnetLong = ip2long($subnet);
                $maskBits = (int) $mask;

                if ($maskBits < 0 || $maskBits > 32) {
                    continue;
                }

                $maskLong = -1 << 32 - $maskBits;

                if (($ipLong & $maskLong) === ($subnetLong & $maskLong)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * {start|Y/m/d (w) H:i} / {end|...} を置換
     */
    private function formatMaintenanceMessage(?string $message, array $term): string
    {
        $message = (string) ($message ?? '');
        if ($message === '') {
            return $message;
        }

        return preg_replace_callback(
            '/\{(\w+)\|([^}]+)\}/',
            function ($m) use ($term) {
                $key = $m[1]; // start|end
                $fmt = $m[2];

                $value = $term[$key] ?? null;
                if (! $value) {
                    return $m[0]; // 置換せず原文
                }

                $date = Carbon::createFromFormat('Y-m-d H:i:s', $value);

                // 曜日 (w) を日本語に
                if (str_contains($fmt, 'w')) {
                    $weekday = $this->mapDayOfWeek((int) $date->format('N'));
                    $fmt = str_replace('w', $weekday, $fmt);
                }

                return $date->format($fmt);
            },
            $message,
        );
    }

    private function mapDayOfWeek(int $n): string
    {
        return [
            1 => '月',
            2 => '火',
            3 => '水',
            4 => '木',
            5 => '金',
            6 => '土',
            7 => '日',
        ][$n] ?? '未知';
    }

    /**
     * Helper to use getJsonCachedData with a full path if needed,
     * but here we just adapt the global check since it uses a fixed path.
     */
    private function getJsonCachedDataHelper(string $fullPath, string $tenantPlaceholder = 'global'): ?array
    {
        // Split path to dir and file
        $parts = explode('/', $fullPath);
        $file = array_pop($parts);
        $dir = implode('/', $parts);

        return $this->getJsonCachedData($file, $dir, DISK::BACKEND->value, 15552000, $tenantPlaceholder);
    }
}
