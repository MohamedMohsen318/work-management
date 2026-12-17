<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The deployment half of the public page's rate limit (paper 6.2): behind a reverse proxy every visitor looks like the
 * proxy, so thirty requests from anyone would block everybody at once. TRUSTED_PROXIES names the proxy addresses (or
 * "*") and bootstrap/app.php hands them to Laravel's TrustProxies middleware.
 *
 * The value is normalised here, as a pure function, because bootstrap/app.php runs before the container exists and
 * cannot call config(): it reads config/trustedproxy.php itself and passes the raw value in. With nothing set no proxy
 * is trusted, and a forwarded address is ignored rather than believed.
 */
final class TrustedProxies
{
    /** @return array<int, string>|string|null null when no proxy is trusted */
    public static function normalise(mixed $value): array|string|null
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $value = trim($value);

        if ($value === '*') {
            return '*';
        }

        $proxies = array_values(array_filter(array_map(trim(...), explode(',', $value)), fn (string $proxy): bool => $proxy !== ''));

        return $proxies === [] ? null : $proxies;
    }
}
