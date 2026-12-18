<?php

declare(strict_types=1);

namespace App\Providers;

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
