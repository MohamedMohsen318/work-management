<?php

declare(strict_types=1);

namespace App\Services\Teams;

use App\Enums\TeamKind;
use App\Enums\UserRole;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;

/**
 * The one place that reads a team kind off a team, a person or a ticket.
 *
 * A team's kind is a column the schema half owns; reading it through here means the read works whether or not the
 * model casts it yet, and that "which kind is this person" has one answer for every policy, scope and service.
 */
final class TeamKinds
{
    public static function ofTeam(?Team $team): ?TeamKind
    {
        if (! $team instanceof Team) {
            return null;
        }

        $kind = $team->getAttribute('kind');

        if ($kind instanceof TeamKind) {
            return $kind;
        }

        return is_string($kind) && $kind !== '' ? TeamKind::tryFrom($kind) : null;
    }

    public static function ofTicket(?Ticket $ticket): ?TeamKind
    {
        return self::ofTeam($ticket?->team);
    }

    /** The kind a person's role belongs to; the owner belongs to neither team. */
    public static function ofUser(?User $user): ?TeamKind
    {
        return match ($user?->role) {
            UserRole::TechnicalTeamManager, UserRole::TechnicalTeamMember => TeamKind::Technical,
            UserRole::OperationsTeamManager, UserRole::OperationsTeamMember => TeamKind::Operations,
            default => null,
        };
    }

    public static function isManager(?User $user): bool
    {
        return in_array($user?->role, [UserRole::TechnicalTeamManager, UserRole::OperationsTeamManager], true);
    }

    public static function isOwner(?User $user): bool
    {
        return $user?->role === UserRole::Owner;
    }

    /** The manager role of one kind. */
    public static function managerFor(TeamKind $kind): UserRole
    {
        return $kind === TeamKind::Technical ? UserRole::TechnicalTeamManager : UserRole::OperationsTeamManager;
    }
}
