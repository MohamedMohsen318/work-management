<?php

declare(strict_types=1);

return [

    'headers' => [
        'enabled' => (bool) env('SECURITY_HEADERS', true),
    ],

    'share' => [
        'default_expiry_days' => (int) env('SHARE_DEFAULT_EXPIRY_DAYS', 90),
    ],

    'hsts' => [
        'enabled' => (bool) env('SECURITY_HSTS', false),
        'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
    ],
];
