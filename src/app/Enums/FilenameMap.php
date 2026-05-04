<?php

namespace App\Enums;

use Illuminate\Support\Facades\App;
use ValueError;

enum FilenameMap: string
{
    case User = 'user.csv';
  
    /**
     * Japanese display names only.
     */
    private const JA_LABELS = [
        'User' => 'ユーザー.csv',
    ];

    /**
     * Always return the Japanese label (or fallback to the raw filename).
     */
    public function displayName(): string
    {
        return self::JA_LABELS[$this->name] ?? $this->value;
    }

    /**
     * Locale‐aware label:
     * - Japanese locale → Japanese display name
     * - any other locale → raw filename
     */
    public function label(): string
    {
        return App::getLocale() === 'ja' ? $this->displayName() : $this->value;
    }

    /**
     * Return the raw filename.
     */
    public function toString(): string
    {
        return $this->value;
    }

    /**
     * Given a filename value, return the locale-aware label, or null if not found.
     */
    public static function getMappedName(string $filename): ?string
    {
        try {
            return self::from($filename)->label();
        } catch (ValueError) {
            return null;
        }
    }
}
