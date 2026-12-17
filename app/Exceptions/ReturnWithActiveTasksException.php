<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Technical may return a ticket with blocked tasks (they become stranded), never with work still running (paper 4.7). */
final class ReturnWithActiveTasksException extends BusinessRuleException
{
    /** @param list<string> $tasks */
    public function __construct(public readonly array $tasks)
    {
        parent::__construct(__('workflow.return_with_active_tasks', ['tasks' => implode(', ', $tasks)]));
    }

    public function context(): array
    {
        return ['tasks' => $this->tasks];
    }
}
