<?php

declare(strict_types=1);

namespace App\Services\Teams;

use App\Enums\TeamKind;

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
