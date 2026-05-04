<?php

namespace App\Enums;

/**
 * Toastr-compatible notification types.
 *
 * Examples:
 *   NotiType::SUCCESS->value;              // "success"
 *   NotiType::DANGER->toToastrType();      // "error"
 *   NotiType::coerce('fatal');             // NotiType::DANGER
 */
enum NotiType: string
{
    case SUCCESS = 'success';
    case INFO = 'info';
    case WARNING = 'warning';
    case ERROR = 'error';
    case DANGER = 'danger'; // Bootstrap alias → treated like ERROR

    /** Same as ->value */
    public function toString(): string
    {
        return $this->value;
    }

    /** Map to a real Toastr method name */
    public function toToastrType(): string
    {
        return match ($this) {
            self::DANGER => 'error',
            default => $this->value,
        };
    }

    /** Default (JP) titles; tweak to your taste */
    public function defaultTitle(): string
    {
        return match ($this) {
            self::SUCCESS => '保存完了',
            self::INFO => 'お知らせ',
            self::WARNING => '注意',
            self::ERROR, self::DANGER => 'エラー',
        };
    }

    /** Sensible defaults per type */
    public function defaultToastOptions(): array
    {
        $base = ['progressBar' => true];

        return match ($this) {
            self::SUCCESS => $base + ['timeOut' => 2500],
            self::INFO => $base + ['timeOut' => 3000],
            self::WARNING => $base + ['timeOut' => 5000, 'closeButton' => true],
            self::ERROR, self::DANGER => $base + [
                'timeOut' => 0,
                'extendedTimeOut' => 0,
                'closeButton' => true,
                'tapToDismiss' => false,
            ],
        };
    }

    /** Useful if you log alongside rendering */
    public function toLogLevel(): string
    {
        return match ($this) {
            self::SUCCESS, self::INFO => 'info',
            self::WARNING => 'warning',
            self::ERROR, self::DANGER => 'error',
        };
    }

    /** Case/alias tolerant parsing with fallback */
    public static function coerce(null|string|int|self $in, self $fallback = self::INFO): self
    {
        if ($in instanceof self) {
            return $in;
        }
        if ($in === null) {
            return $fallback;
        }

        $s = is_int($in) ? (string) $in : strtolower(trim((string) $in));
        if ($m = self::tryFrom($s)) {
            return $m;
        }

        return match ($s) {
            'ok', 'done', 'pass', 'passed' => self::SUCCESS,
            'information', 'notice' => self::INFO,
            'warn', 'caution' => self::WARNING,
            'err', 'error', 'fail', 'failed' => self::ERROR,
            'fatal', 'critical', 'severe', 'panic' => self::DANGER,
            default => $fallback,
        };
    }
}
