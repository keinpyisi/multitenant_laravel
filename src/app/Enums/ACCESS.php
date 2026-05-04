<?php

namespace App\Enums;

/**
 * Enum ACCESS
 *
 * Defines the url used across the application.
 * Each case maps to a Laravel `filesystems.php` disk configuration key.
 *
 * @enum string
 */
enum ACCESS: string
{
    case BACKEND = 'backend';
    case FRONTEND = 'frontend';
    case ADMIN = 'admin';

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
