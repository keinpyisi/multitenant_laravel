<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    'microsoft_teams' => [
        'webhook_url' => env('TEAMS_WEBHOOK_URL'),
    ],
    'backlog' => [
        'enabled' => env('BACKLOG_REPORT_ENABLE', false),
        'space_url' => env('BACKLOG_SPACE_URL'),
        'project_id' => env('BACKLOG_PROJECT_ID'),
        'issue_type' => env('BACKLOG_ISSUE_TYPE', 'バグ'),
        'priority' => env('BACKLOG_PRIORITY', 'High'),
    ],
];
