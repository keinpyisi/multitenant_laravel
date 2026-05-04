<?php

namespace App\Enums;

/**
 * Enum DISK
 *
 * Defines the storage disk types used across the application.
 * Each case maps to a Laravel `filesystems.php` disk configuration key.
 *
 * @enum string
 *
 * Cases:
 * - BACKEND: Tenant backend storage (e.g., `storage/tenants`)
 * - FRONTEND: Tenant frontend storage (e.g., `storage/front_tenants`)
 * - PUBLIC: Public disk (e.g., `storage/app/public`)
 * - PRIVATE: Local-only private disk (e.g., `storage/app/local`)
 * - S3: AWS S3 remote disk
 * - SETTING: Tenant settings storage
 * - LOG: Tenant log storage
 */
enum DISK: string
{
    case BACKEND = 'tenant';
    case FRONTEND = 'front_tenant';
    case PUBLIC = 'public';
    case PRIVATE = 'local';
    case S3 = 's3';
    case SETTING = 'tenant_settings';
    case LOG = 'log_tenant';
    case SQLITE = 'sqlite_blob';

    /**
     * Get the string representation of the disk enum.
     *
     * @return string The disk value (e.g., 'tenant', 's3')
     */
    public function toString(): string
    {
        return $this->value;
    }
}
