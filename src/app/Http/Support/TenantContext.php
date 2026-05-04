<?php

namespace App\Http\Support;

/**
 * TenantContext
 *
 * This class provides a centralized in-memory context container for storing
 * tenant-specific and request-specific values during the lifecycle of a request.
 *
 * Typical usage includes storing tenant ID, name, configuration, and localized
 * settings such as GTM, Firebase, and translations, which are then accessible
 * across middleware, services, and controllers via the TenantContext facade.
 *
 * This pattern avoids polluting the Laravel config or session with volatile,
 * request-bound data.
 *
 * Example usage:
 * ```
 * TenantContext::set('tenant_id', $tenant->id);
 * $name = TenantContext::get(TenantContextKey::TENANT_NAME->value);
 * $all = TenantContext::all();
 * ```
 */
class TenantContext
{
    /**
     * The internal storage for tenant-bound context data.
     *
     * @var array<string, mixed>
     */
    protected array $data = [];

    /**
     * Set a context value by key.
     *
     * @param  string  $key  The name of the context variable.
     * @param  mixed  $value  The value to store.
     */
    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    /**
     * Get all currently stored context data.
     *
     * @return array<string, mixed> All context key-value pairs.
     */
    public function all(): array
    {
        return $this->data;
    }

    /**
     * Retrieve a context value by key, with optional default.
     *
     * @param  string  $key  The name of the context variable.
     * @param  mixed  $default  Default value if key is not found.
     * @return mixed The stored value or the default.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }
}
