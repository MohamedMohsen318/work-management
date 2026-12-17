<?php

declare(strict_types=1);

namespace App\Exceptions;

/** A task is created for the ticket's current team and never moves afterwards (paper 4.7). */
final class TaskTeamMismatchException extends BusinessRuleException
{
    public function __construct(public readonly string $ticketTeam, public readonly string $taskTeam)
    {
        parent::__construct(__('workflow.task_team_mismatch', ['ticket_team' => $ticketTeam, 'task_team' => $taskTeam]));
    }

    public function context(): array
    {
        return ['ticket_team' => $this->ticketTeam, 'task_team' => $this->taskTeam];
    }
}
