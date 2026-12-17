<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\Task;

/** Derived state of one task, so no view or service has to repeat the rule. */
trait TaskState
{
    public function isBacklog(): bool
    {
        return $this->sprint_id === null;
    }

    /** Blocked AND inside a sprint. SQL twin: scopeStalled(). */
    public function isStalled(): bool
    {
        return $this->status->isStalled($this->sprint_id);
    }

    /**
     * Open work (never a draft, never finished) whose due day is before today. The comparison is by calendar day
     * (Task::dueDay()), exactly like the SQL twin scopeOverdue().
     */
    public function isOverdue(): bool
    {
        return $this->status->isOpen()
            && $this->due_date !== null
            && strcmp($this->due_date->toDateString(), Task::dueDay()) < 0;
    }

    /** Percentage of completed checklist items (0 when the task has no checklist). Uses loaded relation when available. */
    public function checklistPercent(): int
    {
        $items = $this->relationLoaded('checklistItems') ? $this->checklistItems : $this->checklistItems()->get();

        return $items->isEmpty() ? 0 : (int) round($items->where('is_done', true)->count() / $items->count() * 100);
    }
}
