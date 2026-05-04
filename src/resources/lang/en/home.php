<?php

return [
    'text_001' => 'Dashboard',
    'text_002' => 'Unified chart duration and update controls.',
    'text_003' => 'Daily',
    'text_004' => 'Weekly',
    'text_005' => 'Monthly',
    'text_006' => 'Update All',
    'text_007' => 'Loading...',
    'text_008' => 'No Data',
    'text_009' => 'Recent Activity',
    'text_010' => 'Recent system events',
    'text_011' => 'Loading...',
    'text_012' => 'No recent activity yet',
    'text_013' => 'Load More',
    'text_014' => 'No information to display yet',
    'text_015' => 'Grant permissions to view stats and charts here.',
    'text_016' => 'Update Chart',
    'text_017' => 'Save as PNG',
    'text_018' => 'Top Page Widget Definition',
    'text_019' => 'Select Widgets to display on the top page (multiple selectable).',
    'text_020' => 'Display order is controlled by Widget settings.',
    'text_022' => 'Top Page Charts Definition',
    'text_023' => 'Select chart metrics for the dashboard.',
    'text_024' => 'Displayed in selected order. Metrics are ApexCharts rendering keys.',
    'text_025' => 'Top Page Widgets',
    'text_026' => 'Top Page Charts',
    'text_027' => 'Chart loads when this area is near the viewport',
    'update' => 'Update',

    // Stat Cards
    'stat' => [
        'monthly_order' => 'Monthly Orders',
        'monthly_usage' => 'Monthly Usage Amount',
        'assigned_store_monthly_order' => '[Product] Monthly Orders',
        'store_manager_pending_monthly_order' => '[Product] Pending Store Manager Approval',
        'hansoku_store_manager_pending_monthly_order' => '[Promotion] Pending Store Manager Approval',
        'headquarter_pending_monthly_order' => '[Product] Pending HQ Approval',
        'hansoku_headquarter_pending_monthly_order' => '[Promotion] Pending HQ Approval',
        'supplier_pending_monthly_order' => '[Product] Pending Supplier Approval',
        'hansoku_supplier_pending_monthly_order' => '[Promotion] Pending Supplier Approval',
        'delivery_pending_monthly_order' => '[Product] Pending Delivery',
        'hansoku_delivery_pending_monthly_order' => '[Promotion] Pending Delivery',
        'unconfirmed_rejected_orders' => '[Product] Unconfirmed Rejections',
        'hansoku_unconfirmed_rejected_orders' => '[Promotion] Unconfirmed Rejections',
        'hansoku_monthly_requests_by_promotion_dept' => '[Promotion] Monthly Requests',
        // Dynamic
        'monthly_usage_main_category' => '[:prefix] Monthly Usage (:name)',
        'prefix' => [
            'product' => 'Product Order',
            'dynamic_form' => 'Promotion Request',
        ],
    ],

    // Charts
    'chart' => [
        'order_volume' => [
            'label' => 'Order Volume Trend',
            'description' => 'Daily/Weekly/Monthly order volume',
        ],
        'cost_breakdown' => [
            'label' => 'Cost Breakdown Trend',
            'description' => 'Cost breakdown by category or date',
        ],
        'estimate_vs_actual' => [
            'label' => 'Estimate vs Actual Cost',
            'description' => 'Comparison of budget vs actual spend',
        ],
        'orders_by_status' => [
            'label' => 'Orders by Status',
            'description' => 'Order count by current status',
        ],
        'log_timeline' => [
            'label' => 'Order Log Timeline',
            'description' => 'System order timeline display',
        ],
        'activity_timeline' => [
            'label' => 'Activity Timeline',
            'description' => 'User activity log timeline',
        ],
        'active_vs_idle' => [
            'label' => 'Active vs Idle Users',
            'description' => 'User activity status validation',
        ],
        'order_lifecycle' => [
            'label' => 'Order Lifecycle',
            'description' => 'Flow of order state transitions',
        ],
        'cost_efficiency' => [
            'label' => 'Cost Efficiency per Store',
            'description' => 'Efficiency analysis (cost per order, etc.)',
        ],
        'approval_delay' => [
            'label' => 'Approval Delay Analysis',
            'description' => 'Status of approval process delays',
        ],
    ],
];
