<?php

declare(strict_types=1);

namespace App\Services\Administration;

use RuntimeException;

/** Shared by preflight and M-2. Explicit review beats an automatic suggestion. */
final class LegacyCustomerClassification
{
    /** @return array<string, string> */
    public static function decisions(): array
    {
        $path = getenv('PHASE1_CUSTOMER_DECISIONS');

        if ($path === false || $path === '') {
            return [];
        }

        $text = file_get_contents($path);
        $items = is_string($text) ? json_decode($text, true, flags: JSON_THROW_ON_ERROR) : null;

        if (! is_array($items)) {
            throw new RuntimeException('Phase 1 decisions must be a JSON object keyed by customer SHA-256.');
        }

        foreach ($items as $key => $kind) {
            if (! is_string($key) || preg_match('/^[a-f0-9]{64}$/D', $key) !== 1 || ! in_array($kind, ['person', 'company'], true)) {
                throw new RuntimeException('A Phase 1 decision is invalid. Expected SHA-256: person or company.');
            }
        }

        return $items;
    }

    public static function normalize(?string $raw): string
    {
        return trim(preg_replace('/\s+/u', ' ', $raw ?? '') ?? ($raw ?? ''));
    }

    /** @param array<string, string> $decisions */
    public static function kind(?string $raw, array $decisions): string
    {
        $name = self::normalize($raw);

        if ($name === '') {
            return 'empty';
        }

        $decision = $decisions[hash('sha256', (string) $raw)] ?? null;

        if ($decision !== null) {
            return $decision;
        }

        // Explicit organization words only. Personal-name shapes overlap with company names.
        if (preg_match('/(?:^|[^\p{L}\p{N}])(?:inc|llc|ltd|gmbh|plc|co|company|corp|corporation|limited|holdings|شركة|شركه|مؤسسة|مؤسسه)(?:$|[^\p{L}\p{N}])/iu', $name) === 1) {
            return 'company';
        }

        return 'review';
    }
}
