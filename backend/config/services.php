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

    'chargily_v2' => [
        'enabled' => (bool) env('CHARGILY_V2_ENABLED', false),
        'mode' => env('CHARGILY_V2_MODE', 'test'),
        'base_url' => env('CHARGILY_V2_BASE_URL', 'https://pay.chargily.dz/test/api/v2'),
        'public_key' => env('CHARGILY_V2_PUBLIC_KEY'),
        'secret_key' => env('CHARGILY_V2_SECRET_KEY'),
        'webhook_secret' => env('CHARGILY_V2_WEBHOOK_SECRET'),
        'locale' => env('CHARGILY_V2_LOCALE', 'fr'),
    ],

    'billing' => [
        'default_gateway' => env('BILLING_DEFAULT_GATEWAY', 'sandbox_test'),
        'webhook_tolerance_seconds' => (int) env('BILLING_WEBHOOK_TOLERANCE_SECONDS', 300),
        'sandbox_webhook_secret' => env('BILLING_SANDBOX_WEBHOOK_SECRET', 'sandbox-webhook-dev-secret-change-in-prod'),
        'grace_period_days' => (int) env('BILLING_GRACE_PERIOD_DAYS', 7),
        'platform_tax_rate_bps' => (int) env('BILLING_PLATFORM_TAX_RATE_BPS', 1900),
    ],

];
