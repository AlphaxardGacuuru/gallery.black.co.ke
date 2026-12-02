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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
        // Mailgun > Sending > Webhooks > HTTP webhook signing key. Not the
        // API key.
        'webhook_signing_key' => env('MAILGUN_WEBHOOK_SIGNING_KEY'),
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
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_CALLBACK_URL'),
    ],

    'vonage' => [
        'key' => env('VONAGE_KEY'),
        'secret' => env('VONAGE_SECRET'),
        'sms_from' => env('VONAGE_SMS_FROM', '254700364446'),
    ],

    'unsplash' => [
        'access_key' => env('UNSPLASH_ACCESS_KEY'),
        'base_url' => 'https://api.unsplash.com',
        // Seed photos (see PostSeedPhotos) rotate through these searches.
        'queries' => [
            'nairobi',
            'nairobi city',
            'nairobi street',
            'kenya',
            'kenya landscape',
            'kenya wildlife',
            'maasai mara',
            'mombasa',
            'kenyan people',
            'lamu kenya',
        ],
    ],

    'kopokopo' => [
        'environment' => env('KOPOKOPO_ENV', 'live'),
        // The till/paybill number this app receives payments into (e.g. the
        // extra photo-slot purchase), not environment-specific like the API
        // credentials above, so it lives at the top level.
        'till_number' => env('KOPOKOPO_TILL_NUMBER'),
        'sandbox' => [
            'clientId' => env('KOPOKOPO_CLIENT_ID_SANDBOX'),
            'clientSecret' => env('KOPOKOPO_CLIENT_SECRET_SANDBOX'),
            'apiKey' => env('KOPOKOPO_API_KEY_SANDBOX'),
            'baseUrl' => env('KOPOKOPO_BASE_URL_SANDBOX'),
        ],
        'live' => [
            'clientId' => env('KOPOKOPO_CLIENT_ID'),
            'clientSecret' => env('KOPOKOPO_CLIENT_SECRET'),
            'apiKey' => env('KOPOKOPO_API_KEY'),
            'baseUrl' => env('KOPOKOPO_BASE_URL'),
        ],
    ],

    // The AI that answers support tickets (see App\Ai\Agents\SupportAgent).
    // The provider's API key lives in config/ai.php.
    'support_assistant' => [
        'provider' => env('SUPPORT_AI_PROVIDER', 'gemini'),
        'model' => env('SUPPORT_AI_MODEL', 'gemini-3.1-flash-lite'),
        // After this many AI replies on one ticket, it goes to a person
        // instead, so a stuck loop can't run up the bill. High enough that
        // a real conversation never reaches it (a reply costs a fraction
        // of a cent); the assistant hands over itself when a person must act.
        'max_replies' => (int) env('SUPPORT_AI_MAX_REPLIES', 40),
    ],

    'signup_screening' => [
        'provider' => env('SIGNUP_SCREENING_AI_PROVIDER', 'gemini'),
        'model' => env('SIGNUP_SCREENING_AI_MODEL', 'gemini-3.1-flash-lite'),
        // How many look-alike accounts the agent is shown at most.
        'max_candidates' => (int) env('SIGNUP_SCREENING_MAX_CANDIDATES', 10),
    ],

    // The admin's analytics chat (AnalyticsAgent).
    'analytics_assistant' => [
        'provider' => env('ANALYTICS_AI_PROVIDER', 'gemini'),
        'model' => env('ANALYTICS_AI_MODEL', 'gemini-3.1-flash-lite'),
    ],
];
