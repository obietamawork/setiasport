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

    'resend' => [
        'key' => env('RESEND_API_KEY'),
        'webhook_secret' => env('RESEND_WEBHOOK_SECRET'),
    ],

    // Kode verifikasi Google Search Console dan Bing Webmaster Tools (KEP-185),
    // isi atribut content dari tag meta yang diberikan keduanya. Tidak perlu
    // diisi kalau situs sudah diverifikasi lewat DNS.
    'verifikasi_situs' => [
        'google' => env('GOOGLE_SITE_VERIFICATION'),
        'bing' => env('BING_SITE_VERIFICATION'),
    ],

    // Kabar otomatis ke Bing dan mesin pencari IndexNow lain saat produk
    // berubah (KEP-186). Kunci bebas, 32 huruf/angka; kosong = tidak dikirim.
    'indexnow' => [
        'kunci' => env('INDEXNOW_KEY'),
    ],

    // Lapis AI chatbot CS (KEP-152). Tanpa kunci, lapis AI dilewati dan
    // pertanyaan yang tidak ada di FAQ langsung diteruskan ke admin.
    'openrouter' => [
        'key' => env('OPENROUTER_API_KEY'),
        'url' => env('OPENROUTER_URL', 'https://openrouter.ai/api/v1/chat/completions'),
        'timeout' => (int) env('OPENROUTER_TIMEOUT', 20),
    ],

];
