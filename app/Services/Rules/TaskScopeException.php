<?php

declare(strict_types=1);

namespace App\Services\Rules;

/** A person tried to act on a team, sprint or assignee that is outside what their role allows (see TaskTeamGuard). */
final class TaskScopeException extends BusinessRuleException
{
    private function __construct(string $key)
    {
        parent::__construct(__('task_scope.'.$key));
    }

    public static function teamNotAllowed(): self
    {
        return new self('team_not_allowed');
    }

    public static function teamChangeNotAllowed(): self
    {
        return new self('team_change_not_allowed');
    }

    public static function sprintForManagersOnly(): self
    {
        return new self('sprint_for_managers_only');
    }

    public static function assigneesOutsideTeam(): self
    {
        return new self('assignees_outside_team');
    }
}
