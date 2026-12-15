<?php

declare(strict_types=1);

return [
    // response headers added by App\Http\Middleware\SecurityHeaders
    'headers' => [
        'enabled' => (bool) env('SECURITY_HEADERS', true),
    ],

    // sent only over HTTPS (directly or through a trusted proxy) and only when switched on
    'hsts' => [
        'enabled' => (bool) env('SECURITY_HSTS', false),
        'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
    ],
];
