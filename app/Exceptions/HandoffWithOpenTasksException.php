<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Operations cannot hand a ticket over while one of its own tasks is still open (paper 4.7). */
final class HandoffWithOpenTasksException extends BusinessRuleException
{
    /** @param list<string> $tasks */
    public function __construct(public readonly array $tasks)
    {
        parent::__construct(__('workflow.handoff_with_open_tasks', ['tasks' => implode(', ', $tasks)]));
    }

    public function context(): array
    {
        return ['tasks' => $this->tasks];
    }
}
