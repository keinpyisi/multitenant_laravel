<?php

namespace App\Enums;

/**
 * Enum Tenant
 *
 * Represents customized tenant identifiers used for multi-tenant logic.
 * Useful for specifying a particular customized tenant or all tenants when performing operations.
 *
 * @enum string
 *
 * @method static Tenant ALL()    Represents all tenants (empty string)
 * @method static Tenant ASCON() Represents the 'ascon' tenant
 */
enum Tenant: string
{
    case ALL = '';
    case ASCON = 'ascon';

    /**
     * Get the string representation of the tenant.
     *
     * @return string The underlying value (e.g., '', 'ascon')
     */
    public function toString(): string
    {
        return $this->value;
    }
}
