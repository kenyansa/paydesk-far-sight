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

    // Brevo's HTTP email API (MAIL_MAILER=brevo). Used on hosts that block
    // outbound SMTP, such as Render's free tier. See AppServiceProvider.
    'brevo' => [
        'key' => env('BREVO_API_KEY'),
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
     * Safaricom Daraja (M-Pesa STK Push). All secrets come from the environment.
     * The callback URL is {callback_base_url}/api/v1/mpesa/callback/{callback_secret}.
     */
    'mpesa' => [
        'env' => env('MPESA_ENV', 'sandbox'),
        'base_url' => env('MPESA_ENV', 'sandbox') === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke',
        'consumer_key' => env('MPESA_CONSUMER_KEY'),
        'consumer_secret' => env('MPESA_CONSUMER_SECRET'),
        'passkey' => env('MPESA_PASSKEY'),
        'shortcode' => env('MPESA_SHORTCODE', '174379'),
        'callback_base_url' => env('MPESA_CALLBACK_BASE_URL'),
        'callback_secret' => env('MPESA_CALLBACK_SECRET'),
        // Empty list = allowlist disabled (the URL secret is always checked).
        'allowed_ips' => array_filter(array_map('trim', explode(',', (string) env('MPESA_ALLOWED_IPS', '')))),
        'stk_expiry_seconds' => (int) env('MPESA_STK_EXPIRY_SECONDS', 120),
        // HTTP timeout for Daraja calls.
        'timeout_seconds' => (int) env('MPESA_TIMEOUT_SECONDS', 15),
        // If STK Query itself keeps failing, a payment stays pending this long past expiry before timing out.
        'sweep_error_grace_seconds' => (int) env('MPESA_SWEEP_ERROR_GRACE_SECONDS', 300),
        // Bind FakeMpesaClient instead of the real Daraja client (tests, offline demos).
        'fake' => (bool) env('MPESA_FAKE', false),
    ],

];
