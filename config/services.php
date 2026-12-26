<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS, Telegram, and MikroTik provisioning defaults.
    | Registering all custom env variables here ensures `php artisan config:cache`
    | works safely in production.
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

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN', ''),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET', ''),
        'timeout' => (int) env('TELEGRAM_API_TIMEOUT', 15),
        'sync_timeout' => (int) env('TELEGRAM_SYNC_TIMEOUT', 5),
        'noc_chat_id' => trim((string) env('TELEGRAM_NOC_CHAT_ID', '')),
        'noc_thread_id' => (int) env('TELEGRAM_NOC_THREAD_ID', 0),
    ],

    'mikrotik' => [
        'pppoe_default_password' => env('PPPOE_DEFAULT_PASSWORD'),
        'timeout' => (int) env('MIKROTIK_API_TIMEOUT', 10),
        'attempts' => (int) env('MIKROTIK_API_ATTEMPTS', 2),
    ],

    'billing' => [
        'timeout' => (int) env('BILLING_API_TIMEOUT', 10),
        'allow_http_in_local' => filter_var(env('BILLING_ALLOW_HTTP_IN_LOCAL', true), FILTER_VALIDATE_BOOL),
        'ca_bundle' => env('BILLING_CA_BUNDLE', ''),
        'timezone' => env('BILLING_TIMEZONE', 'Asia/Jakarta'),
        'append_odp_to_customer_name' => filter_var(env('BILLING_APPEND_ODP_NAME', true), FILTER_VALIDATE_BOOL),
        'odp_name_format' => env('BILLING_ODP_NAME_FORMAT', 'compact'),
    ],

    'google_sheets' => [
        'enabled' => filter_var(env('GOOGLE_SHEETS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'spreadsheet_id' => trim((string) env('GOOGLE_SHEETS_SPREADSHEET_ID', '')),
        'credentials_path' => (string) env('GOOGLE_SHEETS_CREDENTIALS_PATH', 'storage/app/private/google-service-account.json'),
        'tab_strategy' => (string) env('GOOGLE_SHEETS_TAB_STRATEGY', 'prefix'),
        'all_tab' => trim((string) env('GOOGLE_SHEETS_ALL_TAB', 'ALL_PSB')),
        'rekap_tab' => trim((string) env('GOOGLE_SHEETS_REKAP_TAB', 'REKAP_SALES')),
        'date_tab' => trim((string) env('GOOGLE_SHEETS_DATE_TAB', 'DATA_PER_TANGGAL')),
        'timeout' => (int) env('GOOGLE_SHEETS_TIMEOUT', 15),
        'timezone' => (string) env('GOOGLE_SHEETS_TIMEZONE', 'Asia/Jakarta'),
    ],

    'backup' => [
        // Written by scripts/backup-form-psb.sh; must match its STATUS_DIR.
        'status_dir' => rtrim((string) env('BACKUP_STATUS_DIR', '/var/lib/form-psb-backup'), '/'),
        // Dedicated private group for the encrypted copies.
        'telegram_chat_id' => trim((string) env('BACKUP_TELEGRAM_CHAT_ID', '')),
        'telegram_thread_id' => (int) env('BACKUP_TELEGRAM_THREAD_ID', 0),
    ],

    'ktp_ocr' => [
        'enabled' => filter_var(env('KTP_OCR_ENABLED', false), FILTER_VALIDATE_BOOL),
        'url' => rtrim((string) env('KTP_OCR_URL', 'http://127.0.0.1:8765'), '/'),
        'timeout' => (int) env('KTP_OCR_TIMEOUT', 15),
    ],

];
