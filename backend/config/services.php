<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    /*
    | Validasi laporan (modul AiValidation). Memakai Claude (Anthropic) sebagai
    | provider utama bila ANTHROPIC_API_KEY diisi; tanpa key jatuh ke rule_based.
    | Transkrip panggilan hotline (CallTranscript) tetap memakai Gemini.
    */

    'ai_validation' => [
        'driver' => env('AI_VALIDATION_DRIVER', 'claude'),
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-haiku-5-5'),
        'version' => env('ANTHROPIC_VERSION', '2026-10-21'),
        'timeout' => (int) env('ANTHROPIC_TIMEOUT', 20),
    ],

    /*
    | Transkrip panggilan (modul CallTranscript). Kunci service account Google
    | dibaca dari berkas, bukan dari env, supaya private key tidak masuk log.
    */

    'drive' => [
        'credentials' => env('GOOGLE_SERVICE_ACCOUNT_JSON'),
        'inbox_folder_id' => env('DRIVE_INBOX_FOLDER_ID'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
        // Audio dikirim bila billing aktif (GEMINI_PAID_TIER=true) atau mode uji coba/demo lokal (GEMINI_ALLOW_FREE_TIER=true).
        'paid_tier' => (bool) env('GEMINI_PAID_TIER', false),
        'allow_free_tier' => (bool) env('GEMINI_ALLOW_FREE_TIER', false),
    ],

    /*
    | Pemantauan error dan waktu respons di Azure Application Insights (SCRUM-69).
    | Kosong berarti mati, jadi pengembangan lokal dan tes tidak mengirim apa pun.
    */

    'application_insights' => [
        'connection_string' => env('APPLICATIONINSIGHTS_CONNECTION_STRING'),
    ],

];
