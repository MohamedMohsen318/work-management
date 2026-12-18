<?php

declare(strict_types=1);

namespace App\Services\Rules;

final class TicketHasOpenTasksException extends BusinessRuleException
{
    /** @param list<string> $tasks */
    public function __construct(public readonly array $tasks, public readonly int $ticketId = 0)
    {
        parent::__construct(__('workflow.close_with_open_tasks', [
            'count' => count($tasks),
            'tasks' => implode(', ', $tasks),
        ]));
    }

    public function context(): array
    {
        return ['tasks' => $this->tasks, 'ticket_id' => $this->ticketId];
    }
}
