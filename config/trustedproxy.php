<?php

declare(strict_types=1);

// read by Illuminate\Http\Middleware\TrustProxies when nothing else configures it; null trusts no proxy
return [
    'proxies' => env('TRUSTED_PROXIES'),
];
