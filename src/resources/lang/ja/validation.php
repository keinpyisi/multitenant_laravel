<?php

return [
    'accepted' => ':attribute を承認してください。',
    'active_url' => ':attribute は有効な URL ではありません。',
    'after' => ':attribute には :date 以降の日付を指定してください。',
    'alpha' => ':attribute にはアルファベットのみ使用できます。',
    'alpha_dash' => ':attribute には英数字、ハイフン（-）、アンダースコア（_）のみ使用できます。',
    'alpha_num' => ':attribute には英数字のみ使用できます。',
    'array' => ':attribute は配列でなければなりません。',
    'before' => ':attribute には :date 以前の日付を指定してください。',
    'between' => [
        'numeric' => ':attribute は :min から :max の間で指定してください。',
        'file' => ':attribute は :min KB から :max KB の間で指定してください。',
        'string' => ':attribute は :min ～ :max 文字で入力してください。',
        'array' => ':attribute は :min ～ :max 個の要素を持たなければなりません。',
    ],
    'boolean' => ':attribute は true または false を指定してください。',
    'confirmed' => ':attribute の確認が一致していません。',
    'date' => ':attribute は有効な日付ではありません。',
    'date_format' => ':attribute は :format 形式で入力してください。',
    'different' => ':attribute と :other には異なる値を指定してください。',
    'digits' => ':attribute は :digits 桁で入力してください。',
    'digits_between' => ':attribute は :min ～ :max 桁で入力してください。',
    'email' => ':attribute には有効なメールアドレスを指定してください。',
    'exists' => '選択された :attribute は存在しません。',
    'file' => ':attribute はファイルでなければなりません。',
    'filled' => ':attribute は必ず入力してください。',
    'gt' => [
        'numeric' => ':attribute は :value より大きい値にしてください。',
        'file' => ':attribute は :value KB より大きいファイルにしてください。',
        'string' => ':attribute は :value 文字より多く入力してください。',
        'array' => ':attribute は :value 個より多くの要素を持たなければなりません。',
    ],
    'gte' => [
        'numeric' => ':attribute は :value 以上にしてください。',
        'file' => ':attribute は :value KB 以上のファイルにしてください。',
        'string' => ':attribute は :value 文字以上で入力してください。',
        'array' => ':attribute は :value 個以上の要素を持たなければなりません。',
    ],
    'image' => ':attribute は画像ファイルでなければなりません。',
    'starts_with' => ':attribute は次のいずれかで始まる必要があります: :values。',
    'ends_with' => ':attribute は次のいずれかで終わる必要があります: :values。',

    // Laravel でよく不足しがちなキー（必要なら）
    'current_password' => 'パスワードが正しくありません。',
    'multiple_of' => ':attribute は :value の倍数でなければなりません。',
    'enum' => '選択された :attribute は正しくありません。',

    // ...既存...

    'attributes' => [
        // カラム表示名をここで日本語化しておくと :attribute が置換されます
        'product_image1' => '商品画像1',
        // 例: 'image.0' のような配列キーならこちらも
        'image.0' => '商品画像1',
    ],
    'in' => '選択された :attribute は正しくありません。',
    'in_array' => ':attribute は :other の中に存在しません。',
    'integer' => ':attribute は整数で入力してください。',
    'ip' => ':attribute は有効な IP アドレスを指定してください。',
    'ipv4' => ':attribute は有効な IPv4 アドレスを指定してください。',
    'ipv6' => ':attribute は有効な IPv6 アドレスを指定してください。',
    'json' => ':attribute は有効な JSON 文字列でなければなりません。',
    'lt' => [
        'numeric' => ':attribute は :value より小さい値にしてください。',
        'file' => ':attribute は :value KB より小さいファイルにしてください。',
        'string' => ':attribute は :value 文字未満で入力してください。',
        'array' => ':attribute は :value 個未満の要素でなければなりません。',
    ],
    'lte' => [
        'numeric' => ':attribute は :value 以下でなければなりません。',
        'file' => ':attribute は :value KB 以下のファイルにしてください。',
        'string' => ':attribute は :value 文字以下で入力してください。',
        'array' => ':attribute は :value 個以下の要素でなければなりません。',
    ],
    'max' => [
        'numeric' => ':attribute は :max 以下で入力してください。',
        'file' => ':attribute は :max KB 以下のファイルにしてください。',
        'string' => ':attribute は :max 文字以内で入力してください。',
        'array' => ':attribute は :max 個以内の要素でなければなりません。',
    ],
    'mimes' => ':attribute は :values 形式のファイルでなければなりません。',
    'mimetypes' => ':attribute は :values 形式のファイルでなければなりません。',
    'min' => [
        'numeric' => ':attribute は :min 以上で入力してください。',
        'file' => ':attribute は :min KB 以上のファイルにしてください。',
        'string' => ':attribute は :min 文字以上で入力してください。',
        'array' => ':attribute は :min 個以上の要素を持たなければなりません。',
    ],
    'not_in' => '選択された :attribute は無効です。',
    'numeric' => ':attribute には数値を指定してください。',
    'password' => 'パスワードが正しくありません。',
    'present' => ':attribute は必ず存在している必要があります。',
    'regex' => ':attribute の形式が正しくありません。',
    'required' => ':attribute は必須項目です。',
    'required_if' => ':other が :value の場合、:attribute は必須です。',
    'required_unless' => ':other が :value でない場合、:attribute は必須です。',
    'required_with' => ':values が入力されている場合、:attribute は必須です。',
    'required_with_all' => ':values がすべて入力されている場合、:attribute は必須です。',
    'required_without' => ':values が入力されていない場合、:attribute は必須です。',
    'required_without_all' => ':values のいずれも入力されていない場合、:attribute は必須です。',
    'same' => ':attribute と :other が一致していません。',
    'size' => [
        'numeric' => ':attribute は :size でなければなりません。',
        'file' => ':attribute は :size KB でなければなりません。',
        'string' => ':attribute は :size 文字で入力してください。',
        'array' => ':attribute は :size 個の要素を持たなければなりません。',
    ],
    'string' => ':attribute は文字列でなければなりません。',
    'timezone' => ':attribute は有効なタイムゾーンを指定してください。',
    'unique' => ':attribute はすでに登録されています。',
    'uploaded' => ':attribute のアップロードに失敗しました。',
    'url' => ':attribute は有効な URL ではありません。',
    'uuid' => ':attribute は有効な UUID でなければなりません。',

    /*
    |--------------------------------------------------------------------------
    | カスタムバリデーションメッセージ
    |--------------------------------------------------------------------------
    */
    'custom' => [
        // free_items.* (order_tenant_define.item_*)
        'free_items.item_1' => [
            'max' => ':attribute は 255 文字以内で入力してください。',
        ],
        'free_items.item_2' => [
            'max' => ':attribute は 255 文字以内で入力してください。',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | 属性名の日本語化
    |--------------------------------------------------------------------------
    */
    'attributes' => [
        // 例:
        // 'email' => 'メールアドレス',
        // 'password' => 'パスワード',
    ],
];
