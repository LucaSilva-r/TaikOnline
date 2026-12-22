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

    // Waddamburo's scorer (the game binary's --rescore mode): plays are scored from their replays with it.
    'waddamburo' => [
        'scorer' => env('WADDAMBURO_SCORER'),
        // The clone of the community chart repository app:sync-community follows (no audio), and its copy of the song database.
        'community' => env('WADDAMBURO_COMMUNITY', storage_path('app/community')),
        // Its git URL; without one nothing is followed.
        'community_repository' => env('WADDAMBURO_COMMUNITY_REPOSITORY'),
        // The private analyzer: read when it runs, so replacing the file needs no deploy.
        'analyzer' => env('WADDAMBURO_ANALYZER', storage_path('analyzer/wdb-analyze')),
    ],

    // The relay for Waddamburo's online play (relay/), for players who can't connect directly. RELAY_URL: its WebSocket
    // address, through the Cloudflare tunnel. RELAY_SECRET: shared with the relay service. Unset: no relay.
    'relay' => [
        'url' => env('RELAY_URL'),
        'secret' => env('RELAY_SECRET'),
    ],

    // Cloudflare Turnstile on the website's login, register and forgot-password forms. Unset secret: no check.
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
