<?php

declare(strict_types=1);

namespace App\Enums;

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

    public function teamKind(): ?TeamKind
    {
        return match ($this) {
            self::Owner => null,
            self::TechnicalTeamManager, self::TechnicalTeamMember => TeamKind::Technical,
            self::OperationsTeamManager, self::OperationsTeamMember => TeamKind::Operations,
        };
    }

    public function canManageProjects(): bool
    {
        return in_array($this, [self::Owner, self::TechnicalTeamManager, self::OperationsTeamManager], true);
    }

    public function canWork(): bool
    {
        return true;
    }

    public function isAdmin(): bool
    {
        return $this === self::Owner;
    }
}
