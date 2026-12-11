<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum UserRole: string
{
    use HasOptions;

    case Admin = 'admin';
    case ProjectManager = 'project_manager';
    case TeamMember = 'team_member';
    case Stakeholder = 'stakeholder';

    public static function langKey(): string
    {
        return 'role';
    }

    public function isAdmin(): bool
    {
        return $this === self::Admin;
    }

    /** Admins and project managers run sprints, backlog and users. */
    public function canManageProjects(): bool
    {
        return in_array($this, [self::Admin, self::ProjectManager], true);
    }

    /** Everyone except stakeholders (read-only) can create and edit work items. */
    public function canWork(): bool
    {
        return $this !== self::Stakeholder;
    }
}
