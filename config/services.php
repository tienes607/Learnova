<?php

$vnpayTmnCode = env('VNPAY_TMN_CODE');
if (blank($vnpayTmnCode)) {
    // An empty server entry can shadow the container variable when Laravel caches configuration.
    $vnpayTmnCode = getenv('VNPAY_TMN_CODE', local_only: true) ?: $vnpayTmnCode;
}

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

    'vnpay' => [
        'allow_sandbox_in_production' => env('VNPAY_ALLOW_SANDBOX_IN_PRODUCTION', false),
        'production' => [
            'enabled' => env('VNPAY_PRODUCTION_ENABLED', false),
            'tmn_code' => env('VNPAY_PRODUCTION_TMN_CODE'),
            'hash_secret' => env('VNPAY_PRODUCTION_HASH_SECRET'),
            'payment_url' => env('VNPAY_PRODUCTION_PAYMENT_URL'),
            'query_url' => env('VNPAY_PRODUCTION_QUERY_URL'),
            'callback_base_url' => env('VNPAY_PRODUCTION_CALLBACK_BASE_URL'),
            'query_ip_address' => env('VNPAY_PRODUCTION_QUERY_IP_ADDRESS'),
        ],
        'railway_public_domain' => env('RAILWAY_PUBLIC_DOMAIN'),
        'tmn_code' => $vnpayTmnCode,
        'hash_secret' => env('VNPAY_HASH_SECRET'),
        'callback_base_url' => env('VNPAY_CALLBACK_BASE_URL'),
        'query_ip_address' => env('VNPAY_QUERY_IP_ADDRESS', '127.0.0.1'),
    ],

    'payouts' => [
        'source_accounts' => [
            'sandbox' => env('PAYOUT_SANDBOX_SOURCE_ACCOUNTS', 'demo-bank-source'),
            'production' => env('PAYOUT_PRODUCTION_SOURCE_ACCOUNTS', ''),
        ],
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
