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

    'whatsapp' => [
        'api_url' => env('WHATSAPP_API_URL', 'https://graph.facebook.com'),
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v27.0'),
        'app_id' => env('WHATSAPP_APP_ID'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
        'oauth_config_id' => env('WHATSAPP_OAUTH_CONFIG_ID'),
        // Where to send the user's browser after a successful OAuth callback.
        'oauth_success_redirect' => env('WHATSAPP_OAUTH_SUCCESS_REDIRECT', '/admin/whatsapp-accounts'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Google OAuth
    |--------------------------------------------------------------------------
    |
    | Credentials used by Laravel Socialite for "Sign in with Google".
    | The redirect URI maps to routes/web.php -> login.google.callback.
    |
    */
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_CLIENT_REDIRECT', '/login/google/callback'),
    ],

    /*
    | M-Pesa (Safaricom Daraja) for WatNexus subscriptions: STK Push prompts
    | and Paybill (C2B) payments with a per-company account number.
    */
    // PostNexus plans are paid on the same PayBill: payments whose account number
    // starts with PN are passed on to PostNexus and not recorded here.
    'postnexus' => [
        'paybill_url' => env('POSTNEXUS_PAYBILL_URL'), // e.g. https://post-nexus.com/webhooks/paybill
        'paybill_secret' => env('POSTNEXUS_PAYBILL_SECRET'), // same as PAYBILL_FORWARD_SECRET in PostNexus
        'account_prefix' => env('POSTNEXUS_ACCOUNT_PREFIX', 'PN'),
    ],

    'mpesa' => [
        'environment' => env('MPESA_ENV', 'sandbox'), // sandbox | production
        'consumer_key' => env('MPESA_CONSUMER_KEY'),
        'consumer_secret' => env('MPESA_CONSUMER_SECRET'),
        // Your Paybill number. Sandbox default is Safaricom's public test Paybill.
        'shortcode' => env('MPESA_SHORTCODE', '174379'),
        // Lipa na M-Pesa Online passkey (sandbox default is Safaricom's public test key).
        'passkey' => env('MPESA_PASSKEY', 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919'),
        // Secret path segment for Safaricom callbacks. Defaults to a value derived from APP_KEY.
        'callback_token' => env('MPESA_CALLBACK_TOKEN'),
        // C2B register URL API version: v1, or v2 for production short codes.
        'c2b_version' => env('MPESA_C2B_VERSION', 'v1'),
        // Prefix for the per-company Paybill account number.
        'account_prefix' => env('MPESA_ACCOUNT_PREFIX', 'WN'),
    ],

];
