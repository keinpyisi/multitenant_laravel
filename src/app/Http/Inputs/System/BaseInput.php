<?php

namespace App\Http\Inputs\System;

use App\Enums\TenantContextKey;
use App\Http\Facades\TenantContext;
use Illuminate\Http\Request;

abstract class BaseInput
{
    public ?string $sort_by = null;

    public ?string $sort_order = null;

    public ?string $keyword = null;

    public ?string $tenant_name = null;

    public mixed $user_id = null;

    public mixed $id = null;

    public ?int $tenant_id = null;

    public array $attributes = [];

    public mixed $per_page;

    public mixed $page;

    public mixed $from_date = null;

    public mixed $to_date = null;

    public ?string $note = null;

    public function __construct()
    {
        $tenantSettings = TenantContext::get(TenantContextKey::SETTINGS->value);
        $this->per_page = $tenantSettings['per_page'] ?? 20; // fallback default 20
    }

    public static function fromArray(array $data): static
    {
        $input = new static;

        foreach ($data as $key => $value) {
            // Assign only if the property exists
            if (property_exists($input, $key)) {
                $input->$key = $value;
            }
        }

        // Load tenant settings from TenantContext
        $tenantSettings = TenantContext::get(TenantContextKey::SETTINGS->value);

        if (is_array($tenantSettings) || is_object($tenantSettings)) {
            foreach ($tenantSettings as $key => $value) {
                // Assign if property exists and not already set
                if (property_exists($input, $key) && empty($input->$key)) {
                    $input->$key = $value;
                }
                // Or assign to attributes if no property
                elseif (! property_exists($input, $key)) {
                    $input->$key = $value;
                }
            }
        }

        return $input;
    }

    public static function fromRequest(Request $request): static
    {
        return static::fromArray($request->all());
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public function __get($key)
    {
        return $this->attributes[$key] ?? null;
    }

    public function __set($key, $value)
    {
        $this->attributes[$key] = $value;
    }

    public function __isset($key)
    {
        return isset($this->attributes[$key]);
    }

    public function hasAttribute($key): bool
    {
        return array_key_exists($key, $this->attributes);
    }
}
