<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\TeamKind;

/**
 * The team names that carry a kind, and which kind each one carries (document 2.8).
 *
 * Two readers: M-3, which classifies the teams already in the database before it can remap a single account, and
 * TeamSeeder, which seeds the same nine names. It is a map and not a query on purpose: a team the map does not know is
 * a team a person has to classify, so both readers refuse instead of guessing.
 */
final class TeamKindMap
{
    /** @var array<string, TeamKind> the seven teams that exist at 22cebf3, plus the two operations teams phase 2 adds */
    public const KIND_BY_NAME = [
        'Platform Engineering' => TeamKind::Technical,
        'Integrations' => TeamKind::Technical,
        'Product' => TeamKind::Technical,
        'Analytics' => TeamKind::Technical,
        'QA' => TeamKind::Technical,
        'Customer Success' => TeamKind::Operations,
        'Store Operations' => TeamKind::Operations,
        'Support Desk' => TeamKind::Operations,
        'Client Onboarding' => TeamKind::Operations,
    ];

    public static function kindFor(?string $teamName): ?TeamKind
    {
        return $teamName === null ? null : (self::KIND_BY_NAME[$teamName] ?? null);
    }
}
