<?php

return [
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_CALLBACK_URL'),
    ],
    'facebook' => [
        'client_id'     => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect'      => env('FACEBOOK_URL'),
    ],
    'twitter' => [
        'client_id'     => env('TWITTER_CLIENT_ID'),
        'client_secret' => env('TWITTER_CLIENT_SECRET'),
        'redirect'      => env('TWITTER_URL'),
    ],
    'github' => [
        'client_id' => env ('GITHUB_CLIENT_ID'),
        'client_secret' => env ('GITHUB_CLIENT_SECRET'),
        'redirect' => env ('GITHUB_REDIRECT'),
    ],
    'linkedin' => [
        'client_id' => env ('LINKEDIN_CLIENT_ID'),
        'client_secret' => env ('LINKEDIN_CLIENT_SECRET'),
        'redirect' => env ('LINKEDIN_REDIRECT')
    ],
    // Ethereum JSON-RPC endpoint used by the "ether" canonizer algorithm (URL + key are concatenated).
    'ether' => [
        'url' => env('ETHER_URL'),
        'key' => env('ETHER_KEY'),
    ],
    // Shared secret for service-to-service calls: X-Api-Token on the v1 store routes and
    // "Authorization: Bearer: <token>" on canonizer/api/commit/change and agree-to-change.
    // Empty disables the token option.
    'canonizer' => [
        'api_token' => env('API_TOKEN'),
        // Queue the tree jobs run on; TreeController checks it for a pending job.
        'queue_name' => env('QUEUE_NAME'),
        // Root URL for tree/timeline links when the request has no Referer. Empty = relative links.
        'referer_url' => env('REFERER_URL', ''),
    ],
    'recaptcha' => [
        'verify_url' => env('RECAPTCHA_SITE_VERIFY_URL', 'https://www.google.com/recaptcha/api/siteverify'),
        'secret' => env('RECAPTCHA_SECRET_KEY'),
        // Reject registrations whose reCAPTCHA check fails. Only tests turn this off.
        'enforce' => (bool) env('RECAPTCHA_ENFORCE', true),
    ],

    'passport' => [
        // Password-grant client used for server-side token issuance. No fallback: blank means "not configured".
        'password_client_id' => env('PASSPORT_PASSWORD_CLIENT_ID'),
        'password_client_secret' => env('PASSPORT_PASSWORD_CLIENT_SECRET'),
        // Client-credentials client secret used by PassportClientSeeder (id 6).
        'client_credentials_secret' => env('PASSPORT_CLIENT_CREDENTIALS_SECRET'),
        // Test-only switch: skips the client-credentials check. Honoured only when APP_ENV=testing.
        'bypass_client_credentials' => (bool) env('PASSPORT_BYPASS_CLIENT_CREDENTIALS', false),
    ],
];
