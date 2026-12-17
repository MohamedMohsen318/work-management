<?php

declare(strict_types=1);

return [
    // response headers added by App\Http\Middleware\SecurityHeaders
    'headers' => [
        'enabled' => (bool) env('SECURITY_HEADERS', true),
    ],

    // the client share link (6.2, Q-14b): a link with no end date works for years, so a new link ends after this long
    // unless the owner explicitly chooses "no expiry"
    'share' => [
        'default_expiry_days' => (int) env('SHARE_DEFAULT_EXPIRY_DAYS', 90),
    ],

    // sent only over HTTPS (directly or through a trusted proxy) and only when switched on
    'hsts' => [
        'enabled' => (bool) env('SECURITY_HSTS', false),
        'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
    ],
];
