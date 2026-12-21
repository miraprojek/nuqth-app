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

    // Payment gateway (D-083). Kunci hanya dari .env; mode sandbox kecuali *_PRODUCTION=true.
    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'production' => (bool) env('MIDTRANS_PRODUCTION', false),
    ],

    'xendit' => [
        'secret_key' => env('XENDIT_SECRET_KEY'),
        'callback_token' => env('XENDIT_CALLBACK_TOKEN'),
    ],

    // AI Pusat Bantuan (Fase 8, D-099). Kunci hanya di .env; kosong = jawaban dari artikel KB saja.
    'ai' => [
        'driver' => env('AI_DRIVER', 'kb'),
        'api_key' => env('AI_API_KEY'),
        'model' => env('AI_MODEL'),
        'base_url' => env('AI_BASE_URL'),
        // Fase 12 (D-128): kunci per penyedia untuk rantai utama + cadangan. Tidak pernah disimpan di DB/UI.
        'penyedia' => [
            'groq' => ['api_key' => env('AI_GROQ_KEY'), 'model' => env('AI_GROQ_MODEL')],
            'openai' => ['api_key' => env('AI_OPENAI_KEY'), 'model' => env('AI_OPENAI_MODEL')],
            'gemini' => ['api_key' => env('AI_GEMINI_KEY'), 'model' => env('AI_GEMINI_MODEL')],
            'anthropic' => ['api_key' => env('AI_ANTHROPIC_KEY'), 'model' => env('AI_ANTHROPIC_MODEL')],
            'kustom' => ['api_key' => env('AI_KUSTOM_KEY'), 'model' => env('AI_KUSTOM_MODEL'), 'base_url' => env('AI_KUSTOM_URL')],
        ],
    ],

    // Web Push VAPID (Fase 8, D-095). Buat dengan `php artisan notifikasi:vapid`.
    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
    ],

    // Masuk dengan Google (Tahap 12A, D-133). Kosong = tombol menampilkan pesan "belum diaktifkan" (tanpa galat).
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/masuk/google/kembali'),
    ],

];
