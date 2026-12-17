<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * A ticket cannot be closed while it still has open tasks, unless the person closing it is the ticket's owner and
 * writes a reason (paper 4.8.6). The message names the count and the task references; the ticket page lists the same
 * tasks with a link to each one, which is where the person is sent back to.
 */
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
