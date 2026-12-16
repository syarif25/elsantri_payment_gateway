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
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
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

    'vendor' => [
        'base_url' => env('VENDOR_BASE_URL'),
        'token' => env('VENDOR_API_TOKEN'),
        'timeout' => (int) env('VENDOR_TIMEOUT', 15),
    ],

    'vps_registrasi' => [
        'url' => env('VPS_REGISTRASI_URL'),
        'internal_token' => env('INTERNAL_API_TOKEN', env('VPS_INTERNAL_TOKEN')),
        'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('INTERNAL_ALLOWED_IPS', env('VPS_ALLOWED_IPS', '127.0.0.1')))))),
        'timeout' => (int) env('VPS_TIMEOUT', 10),
    ],

    'sinkronisasi' => [
        'tapel_aktif' => env('SINKRON_TAPEL_AKTIF', '2026/2027'),
        'mode_default' => env('SINKRON_MODE_DEFAULT', 'NORMAL'),
        'interval_normal_menit' => (int) env('SINKRON_INTERVAL_NORMAL_MENIT', 15),
        'interval_peak_detik' => (int) env('SINKRON_INTERVAL_PEAK_DETIK', 5),
        'limit_backfill' => (int) env('SINKRON_LIMIT_BACKFILL', 100),
    ],

];
