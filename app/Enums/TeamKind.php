<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * The two teams of the target architecture (document 2.8, 3.1): the technical team and the operations team.
 *
 * It is stored in teams.kind, and it is the one fact that a role and a team must agree on: a user's role decides which
 * kind of team they belong to, and a ticket's status decides which kind of team owns it (4.1).
 */
enum TeamKind: string
{
    use HasOptions;

    case Technical = 'technical';
    case Operations = 'operations';

    public static function langKey(): string
    {
        return 'team_kind';
    }
}
