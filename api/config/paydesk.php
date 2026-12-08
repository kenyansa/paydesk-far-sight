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
    ],

    // Origin of the React web portal (CORS, links in emails).
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

];
