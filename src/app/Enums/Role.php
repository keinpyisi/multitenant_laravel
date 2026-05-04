<?php

namespace App\Enums;

/**
 * Role enum for user roles
 *
 * @property string $value The role identifier
 */
enum Role: string
{
    case ADMIN = 'システム管理者(ADMIN)';
    // 業者ロールはsupplier_keyによって自動的に作成されます。

    /**
     * Get the role description
     */
    public function description(): string
    {
        return match ($this) {
            self::ADMIN => 'System administrator with full control',
        };
    }

    public function toString(): string
    {
        return $this->value;
    }
}
