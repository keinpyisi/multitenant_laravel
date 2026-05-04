<?php

namespace App\Enums;

/**
 * Permission enum for user access control
 */
enum Permission: string
{
    case ADMIN = '管理者';
    
    /**
     * Get the permission description
     */
    // ※1 ユーザーマスタ上で部門が未設定な場合は全部門対象とする
    // *1 If no department is set in the user master, all departments will be targeted.
    // ※2 ユーザーマスタ上で担当店舗が未設定な場合は、全店舗対象とする
    // *2 If no assigned stores are set in the user master, all stores will be targeted
    public function description(): string
    {
        return match ($this) {
            self::ADMIN => 'Administrator with full system access｜システム全体へのフルアクセス権限を持つ管理者',
        };
    }

    public function toString(): string
    {
        return $this->value;
    }

    /**
     * Get all permissions required for accessing master and order history views.
     *
     * @return array<Permission>
     */
    public static function defaultViewPermissions(): array
    {
        return [
            self::ADMIN,
        ];
    }

    /**
     * Get the chart type (line, bar, pie, etc.)
     */
    public function chartType(): string
    {
        return match ($this) {
            
        };
    }

    /**
     * Normalize a mixed permission input into an array of Permission enums.
     *
     * @param  mixed  $value  string|Permission|array<string|Permission>
     * @return array<Permission>
     */
    public static function normalizeArray(mixed $value): array
    {
        $values = is_array($value) ? $value : [$value];

        return array_values(
            array_filter(
                array_map(function ($v) {
                    if ($v instanceof self) {
                        return $v;
                    }
                    if (is_string($v)) {
                        return self::tryFrom($v); // null if no match
                    }

                    return null;
                }, $values),
            ),
        );
    }

    // --- NEW: classify charts vs. stat cards ---
    public function isChart(): bool
    {
        return match ($this) {
            
            default => false,
        };
    }

    public function isStat(): bool
    {
        return match ($this) {
            default => false,
        };
    }

    // --- NEW: high-level category for widgets ---
    public function widgetCategory(): ?string
    {
        return $this->isChart() ? 'chart' : ($this->isStat() ? 'stat' : null);
    }

    // --- NEW: stable widget key for routing/registry ---
    public function widgetKey(): ?string
    {
        $category = $this->widgetCategory();
        if ($category === null) {
            return null; // not a widget (regular permission)
        }

        // Build slug from enum name, stripping known prefixes
        $name = $this->name; // e.g., 'CHART_ORDER_VOLUME'
        $base = preg_replace('/^(CHART_|STAT_|DASHBOARD_)/', '', $name); // e.g., 'ORDER_VOLUME'
        $slug = strtolower($base); // e.g., 'order_volume'

        // Special-case: DASHBOARD_* should still live under 'stat'
        // → widgetKey('stat.activity_log') for DASHBOARD_ACTIVITY_LOG
        return $category.'.'.$slug; // e.g., 'chart.order_volume', 'stat.this_month_order_count'
    }

    // --- NEW: one-stop config for the dashboard/frontend ---
    public function widgetConfig(): ?array
    {
        $category = $this->widgetCategory();
        if ($category === null) {
            return null; // not a widget permission
        }

        return [
            'type' => $category, // 'chart' | 'stat'
            'key' => $this->widgetKey(), // e.g., 'chart.order_volume'
            'title' => $this->value, // display label (JP)
            'chartType' => $this->isChart() ? $this->chartType() : null,
        ];
    }

    /**
     * Get all default chart view permissions dynamically.
     *
     * Automatically includes any enum cases that are classified as charts
     * using the isChart() helper.
     *
     * @return array<Permission>
     */
    public static function defaultChartViewPermissions(): array
    {
        return array_values(array_filter(self::cases(), fn (self $p) => $p->isChart()));
    }

    /**
     * Get all default stat card view permissions dynamically.
     *
     * Automatically includes any enum cases classified as stat cards
     * using the isStat() helper.
     *
     * @return array<Permission>
     */
    public static function defaultStatViewPermissions(): array
    {
        return array_values(array_filter(self::cases(), fn (self $p) => $p->isStat()));
    }
}
