<?php

/*
 * PayDesk application settings that are not tied to a third-party service.
 */
return [

    'kyc' => [
        // Storage disk for KYC uploads (see config/filesystems.php).
        'disk' => env('KYC_DISK', 'kyc'),
        // Lifetime of the signed URLs admins use to view documents.
        'signed_url_ttl_minutes' => (int) env('KYC_SIGNED_URL_TTL_MINUTES', 5),
        // Largest accepted upload (PDF, JPG or PNG).
        'max_upload_kb' => (int) env('KYC_MAX_UPLOAD_KB', 5120),
    ],

    'auth' => [
        // One-time passwords: 6 digits, hashed, short-lived, limited attempts (CLAUDE.md).
        'otp_ttl_minutes' => (int) env('OTP_TTL_MINUTES', 5),
        'otp_max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        // Lifetime of the Sanctum token issued after a successful OTP check.
        'token_ttl_minutes' => (int) env('AUTH_TOKEN_TTL_MINUTES', 720),
    ],

    'reconciliation' => [
        // A payment still initiated/pending this long after its STK prompt
        // expired is flagged as stuck_pending (the sweeper runs every minute).
        'stuck_grace_seconds' => (int) env('RECONCILIATION_STUCK_GRACE_SECONDS', 120),
        // Longest date range one run may cover.
        'max_range_days' => 92,
    ],

    // Proxies allowed to set X-Forwarded-For (comma-separated IPs/CIDRs, or *).
    // Needed for the M-Pesa IP allowlist behind nginx/ngrok. Empty = trust none.
    'trusted_proxies' => env('TRUSTED_PROXIES', ''),

    // Origin of the React web portal (CORS, links in emails).
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    /*
     * Public demo (e.g. the hosted copy interviewers try). With DEMO_MODE on,
     * the login page lists the shared demo accounts with their password, and
     * a login code for one of those accounts is returned to the client instead
     * of emailed (their @paydesk.test inboxes don't exist). Every other
     * account keeps the normal emailed code. Never enable with real data.
     */
    // Where the browser build of the payer app is served (e.g. /pay/ in the
    // docker/render image), so the portal can link payers to it. Null = none.
    'payer_app_url' => env('PAYER_APP_URL') ?: null,

    'demo' => [
        'enabled' => (bool) env('DEMO_MODE', false),
        // Comma-separated emails of the shared accounts (the seeded ones by default).
        'accounts' => env('DEMO_ACCOUNTS') ?: 'admin@paydesk.test,merchant@paydesk.test,gov@paydesk.test,payer@paydesk.test',
        // Shown on the login page; the seeder gives these accounts this password.
        'password' => env('SEED_DEFAULT_PASSWORD', ''),
    ],

];
