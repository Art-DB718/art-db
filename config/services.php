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

    'google' => [
        // Google Search Console verification meta tag. Get the raw token from
        // Search Console → 'HTML tag' verification method → content="..." value.
        'site_verification' => env('GOOGLE_SITE_VERIFICATION'),
    ],

    'umami' => [
        // Self-hosted Umami analytics. When both set, layout auto-injects the tracker.
        'src'        => env('UMAMI_SRC'),        // e.g. https://analytics.art-db.org/script.js
        'website_id' => env('UMAMI_WEBSITE_ID'), // UUID from Umami dashboard
    ],

    // Stripe — live secret + webhook signing. Read from config everywhere
    // in app/ (not env() directly), otherwise `php artisan config:cache`
    // on prod silently yields null because env() outside config/ is not
    // populated in cached mode.
    'stripe' => [
        'secret'         => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    // Mailchimp — API key + audience id. DB Webservice row overrides at
    // runtime; this entry is the baseline so an uncached env and a cached
    // config both behave the same.
    'mailchimp' => [
        'api_key' => env('MAILCHIMP_API_KEY'),
        'list_id' => env('MAILCHIMP_LIST_ID'),
    ],

];
