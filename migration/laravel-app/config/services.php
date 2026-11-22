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

    // Kreditkartengarantie. Fehlt einer der drei Werte, ist sie abgeschaltet
    // (lib/hotel/payment/index.ts der Quelle). Ein sk_live_-Schluessel wird
    // ohne allow_live=true abgewiesen.
    'stripe' => [
        'secret' => env('STRIPE_SECRET_KEY'),
        'publishable' => env('STRIPE_PUBLISHABLE_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'allow_live' => env('STRIPE_ALLOW_LIVE') === 'true' || env('STRIPE_ALLOW_LIVE') === true,
    ],

    // Missbrauchsschutz der Buchungsstrecke (app/api/hotel/buchung/route.ts)
    // Vertriebskanal (lib/hotel/channel/index.ts). Ohne alle vier Werte ist
    // kein Kanal eingerichtet; derzeit gibt es nur den Testkanal "mock".
    'channel' => [
        'provider' => env('CHANNEL_PROVIDER'),
        'property_id' => env('CHANNEL_PROPERTY_ID'),
        'token' => env('CHANNEL_API_TOKEN'),
        'webhook_secret' => env('CHANNEL_WEBHOOK_SECRET'),
    ],

    // Geplanter Lauf GET /api/cron/channel (Bearer-Token). Auf Managed
    // Hosting bevorzugt: php artisan schedule:run per Cron.
    'cron_secret' => env('CRON_SECRET'),

    // Kartenerfassung (app/api/hotel/zahlung/setup/route.ts): 10 je Aufrufer,
    // 5 je E-Mail-Adresse in 10 Minuten.
    'card_setup_limits' => [
        'caller' => ['limit' => 10, 'window' => 600],
        'email' => ['limit' => 5, 'window' => 600],
    ],

    'booking_limits' => [
        'caller' => ['limit' => 8, 'window' => 900],
        'email' => ['limit' => 5, 'window' => 900],
    ],

    // Tischreservierung (app/api/reservations/route.ts): 8 je Aufrufer und
    // 4 je E-Mail-Adresse in 10 Minuten.
    'reservation_limits' => [
        'caller' => ['limit' => 8, 'window' => 600],
        'email' => ['limit' => 4, 'window' => 600],
    ],

];
