<?php

return [
    'name' => 'Restaurant OS',
    'api_version' => 'v1',

    'locales' => [
        'default' => env('APP_LOCALE', 'en'),
        'supported' => ['ar', 'fr', 'en'],
        'rtl' => ['ar'],
    ],

    'currency' => [
        'default' => 'DZD',
        'minor_unit' => 2,
    ],

    'security' => [
        'mfa_issuer' => env('RESTAURANT_OS_MFA_ISSUER', 'Restaurant OS'),
        'mfa_challenge_ttl_minutes' => 10,
        'max_login_attempts_per_minute' => 5,
        'lockout_decay_minutes' => 15,
        'developer_token_expiration_minutes' => 480,
        'mobile_token_expiration_minutes' => 43200, // 30 days
    ],

    'realtime' => [
        'kds_driver' => env('KDS_REALTIME_DRIVER', 'polling'),
        'kds_poll_interval_seconds' => 5,
    ],

    'invoicing' => [
        'default_invoice_prefix' => 'INV',
        'default_credit_note_prefix' => 'CN',
        'default_number_format' => '{PREFIX}-{YYYY}-{SEQ:6}',
        'pdf_disk' => 'local',
        'pdf_storage_prefix' => 'private/invoices',
    ],

    'billing' => [
        'platform_invoice_prefix' => 'PLAT',
        'grace_period_days' => 7,
        'max_auto_retry_attempts' => 3,
        'retry_intervals_hours' => [24, 72, 144],
        'supported_gateways' => ['sandbox_test', 'manual_transfer', 'chargily_v2'],
    ],

    'future_modules' => [
        'delivery_management' => false,
        'driver_app' => false,
        'loyalty_program' => false,
        'reservations' => false,
        'inventory_management' => false,
        'multi_branch' => false,
        'multi_currency' => false,
        'custom_domains' => false,
        'ai_menu_assistant' => false,
    ],
];
