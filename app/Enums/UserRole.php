<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * The five roles of the target architecture (document 3.1). The read-only client role is gone with the customer
 * accounts: every role that is left belongs to the owner or to one of the two teams.
 *
 * The three helper methods keep the names they had at 22cebf3, because ninety-nine call sites read them, and they keep
 * their question ("may this role run projects", "may this role do work", "is this the administrator") with the five-role
 * answer. isAdmin() is the owner: the owner is the role that everything was granted to before, under its old name.
 */
enum UserRole: string
{
    use HasOptions;

    case Owner = 'owner';
    case TechnicalTeamManager = 'technical_team_manager';
    case OperationsTeamManager = 'operations_team_manager';
    case TechnicalTeamMember = 'technical_team_member';
    case OperationsTeamMember = 'operations_team_member';

    public static function langKey(): string
    {
        return 'role';
    }

    /** The kind of team this role belongs to; the owner belongs to no team (document 2.8). */
    public function teamKind(): ?TeamKind
    {
        return match ($this) {
            self::Owner => null,
            self::TechnicalTeamManager, self::TechnicalTeamMember => TeamKind::Technical,
            self::OperationsTeamManager, self::OperationsTeamMember => TeamKind::Operations,
        };
    }

    /** The owner and both managers run sprints, the backlog and the user list. */
    public function canManageProjects(): bool
    {
        return in_array($this, [self::Owner, self::TechnicalTeamManager, self::OperationsTeamManager], true);
    }

    /** Nobody is read-only any more: all five roles create and edit work items. */
    public function canWork(): bool
    {
        return true;
    }

    /** The owner. Kept under the old name because every call site asks this question and none asks another. */
    public function isAdmin(): bool
    {
        return $this === self::Owner;
    }
}
