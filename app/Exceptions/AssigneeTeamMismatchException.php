<?php

declare(strict_types=1);

namespace App\Exceptions;

/** An assignee must belong to the team that currently holds the ticket (paper 4.6, answer 2). */
final class AssigneeTeamMismatchException extends BusinessRuleException
{
    public function __construct(public readonly string $person, public readonly string $team)
    {
        parent::__construct(__('workflow.assignee_team_mismatch', ['name' => $person, 'team' => $team]));
    }

    public function context(): array
    {
        return ['person' => $this->person, 'team' => $this->team];
    }
}
