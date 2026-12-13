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

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // UMSC360 Shariah Department payments API (mobile money collections, wallet, withdrawals).
    // The key lives ONLY in .env (UMSC360_KEY). It is sent server-side and never reaches the browser.
    'umsc360' => [
        'base_url' => env('UMSC360_BASE_URL', 'https://access.umsc360.com/api/department/shariah/'),
        'key' => env('UMSC360_KEY'),
        'timeout' => (int) env('UMSC360_TIMEOUT', 20),
        // How long a verified-but-unused payment can still be applied to an application.
        'claim_hours' => (int) env('UMSC360_CLAIM_HOURS', 72),
    ],

];
