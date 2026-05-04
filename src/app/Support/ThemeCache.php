<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;

final class ThemeCache
{
    public const DEFAULT_TTL = 15_552_000; // 6 months

    /**
     * Tenant prefix: e.g. "t:fuji"
     */
    private static function tenantKeyPrefix(): string
    {
        $tenant = current_tenant() ?? 'default';

        // normalize to avoid "Fuji", "fuji ", etc. creating different namespaces
        $tenant = trim((string) $tenant);
        $tenant = $tenant !== '' ? $tenant : 'default';

        return "t:{$tenant}";
    }

    /**
     * Version key that we will bump on any theme/layout setting change
     * Example: "t:fuji:theme:v"
     */
    private static function versionKey(): string
    {
        return self::tenantKeyPrefix().':theme:v';
    }

    /**
     * Get current version (default 1)
     */
    public static function version(): int
    {
        return (int) (Cache::get(self::versionKey()) ?? 1);
    }

    /**
     * Bump/invalidate all theme-dependent caches for the tenant.
     */
    public static function bump(): void
    {
        // increment returns the new value
        $new = Cache::increment(self::versionKey());

        if (! is_int($new) || $new <= 0) {
            Cache::forever(self::versionKey(), 2);
        }
    }

    /**
     * Build a namespaced key including the version.
     */
    public static function key(string $tail): string
    {
        $tail = trim($tail);
        $tail = preg_replace('/\s+/', ' ', $tail) ?? $tail;

        return self::tenantKeyPrefix().':theme:v'.self::version().':'.$tail;
    }

    /**
     * Versioned remember wrapper.
     */
    public static function remember(string $tail, Closure $resolver, int|DateTimeInterface|CarbonInterface|null $ttl = null): mixed
    {
        $ttl ??= self::DEFAULT_TTL;
        $key = self::key($tail);

        return Cache::remember($key, $ttl, $resolver);
    }

    public static function get(string $tail, mixed $default = null): mixed
    {
        return Cache::get(self::key($tail), $default);
    }

    public static function put(string $tail, mixed $value, int|DateTimeInterface|CarbonInterface|null $ttl = null): void
    {
        $ttl ??= self::DEFAULT_TTL;

        Cache::put(self::key($tail), $value, $ttl);
    }

    public static function forget(string $tail): bool
    {
        return (bool) Cache::forget(self::key($tail));
    }
}
