<?php

return [
    'text_001' => 'ダッシュボード', // ダッシュボード
    'text_002' => '全チャートの期間・更新をここで統一できます。', // 全チャートの期間・更新をここで統一できます。
    'text_003' => '日次', // 日次
    'text_004' => '週次', // 週次
    'text_005' => '月次', // 月次
    'text_006' => 'すべて更新', // すべて更新
    'text_007' => '読み込み中…', // 読み込み中…
    'text_008' => 'データがありません', // データがありません
    'text_009' => '最近の活動', // 最近の活動
    'text_010' => 'システム上の最近のイベント', // システム上の最近のイベント
    'text_011' => '読み込み中…', // 読み込み中…
    'text_012' => '最近の活動はまだありません', // 最近の活動はまだありません
    'text_013' => 'さらに読み込む', // さらに読み込む
    'text_014' => 'まだ表示できる情報がありません', // まだ表示できる情報がありません
    'text_015' => '権限を許可すると、ここに統計とグラフが見られるようになります。', // 権限を許可すると、ここに統計とグラフが見られるようになります。
    'text_016' => 'チャート更新', // チャート更新
    'text_017' => 'PNGで保存', // PNGで保存
    'text_018' => 'TopページWidget定義', // TopページWidget定義
    'text_019' => 'トップページで表示するWidgetを選択します（複数選択可）。', // トップページで表示するWidgetを選択します（複数選択可）。
    'text_020' => '表示順はWidget設定側で制御されます。', // 表示順はWidget設定側で制御されます。
    'text_022' => 'TopページCharts定義', // TopページCharts定義
    'text_023' => 'ダッシュボードで使用するチャートのメトリクスを選択します。', // ダッシュボードで使用するチャートのメトリクスを選択します。
    'text_024' => '選んだ順に表示されます。メトリクスはApexChartsレンダリング用キーです。', // 選んだ順に表示されます。メトリクスはApexChartsレンダリング用キーです。
    'text_025' => 'TopページWidget', // TopページWidget
    'text_026' => 'TopページCharts', // TopページCharts
    'text_027' => '表示エリアに入るとグラフを読み込みます', // 遅延読み込み（Intersection Observer）
    'update' => '更新', // 更新

    // Stat Cards
    'stat' => [
        'monthly_order' => '今月の発注件数',
        'monthly_usage' => '今月の発注金額',
        'assigned_store_monthly_order' => '【定番商品発注】今月の発注件数',
        'store_manager_pending_monthly_order' => '【定番商品発注】店長承認まち件数',
        'hansoku_store_manager_pending_monthly_order' => '【販促物作成依頼】店長承認まち件数',
        'headquarter_pending_monthly_order' => '【定番商品発注】本部承認まち件数',
        'hansoku_headquarter_pending_monthly_order' => '【販促物作成依頼】本部承認まち件数',
        'supplier_pending_monthly_order' => '【定番商品発注】業者承認まち件数',
        'hansoku_supplier_pending_monthly_order' => '【販促物作成依頼】業者承認まち件数',
        'delivery_pending_monthly_order' => '【定番商品発注】出荷まち件数',
        'hansoku_delivery_pending_monthly_order' => '【販促物作成依頼】出荷まち件数',
        'unconfirmed_rejected_orders' => '【定番商品発注】未確認の却下件数',
        'hansoku_unconfirmed_rejected_orders' => '【販促物作成依頼】未確認の却下件数',
        'hansoku_monthly_requests_by_promotion_dept' => '【販促物作成依頼】今月の依頼件数',
        // Dynamic
        'monthly_usage_main_category' => '【:prefix】今月の発注金額(:name)',
        'prefix' => [
            'product' => '定番商品発注',
            'dynamic_form' => '販促物作成依頼',
        ],
    ],

    // Charts
    'chart' => [
        'order_volume' => [
            'label' => '発注件数の推移',
            'description' => '日・週・月ごとの発注数の推移',
        ],
        'cost_breakdown' => [
            'label' => 'コスト内訳の推移',
            'description' => 'カテゴリ別や日付別のコスト内訳',
        ],
        'estimate_vs_actual' => [
            'label' => '見積 vs 実績コスト',
            'description' => '予算と実支出の比較',
        ],
        'orders_by_status' => [
            'label' => 'ステータス別の注文数',
            'description' => '最新ステータス別の注文件数',
        ],
        'log_timeline' => [
            'label' => '発注ログタイムライン',
            'description' => 'システム発注のタイムライン表示',
        ],
        'activity_timeline' => [
            'label' => 'アクティビティタイムライン',
            'description' => 'ユーザー活動ログのタイムライン',
        ],
        'active_vs_idle' => [
            'label' => 'アクティブ vs 非アクティブユーザー',
            'description' => '期間内のユーザーの稼働状況',
        ],
        'order_lifecycle' => [
            'label' => '注文ライフサイクル',
            'description' => '各注文の状態遷移のフロー',
        ],
        'cost_efficiency' => [
            'label' => '店舗ごとのコスト効率',
            'description' => '1件あたりのコストなどを指標とした効率性分析',
        ],
        'approval_delay' => [
            'label' => '承認遅延分析', // Based on implied context, though not explicitly in the snippet I saw, assuming existence or providing fallback
            'description' => '承認プロセスの遅延状況',
        ],
    ],
];
