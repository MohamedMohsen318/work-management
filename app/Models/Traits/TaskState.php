<?php

namespace App\Models\Traits;

/** Derived state of one task, so no view or service has to repeat the rule. */
trait TaskState
{
    public function isBacklog(): bool
    {
        return $this->sprint_id === null;
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->due_date !== null && $this->due_date->isBefore(now()->startOfDay());
    }

    /** Percentage of completed checklist items (0 when the task has no checklist). Uses loaded relation when available. */
    public function checklistPercent(): int
    {
        $items = $this->relationLoaded('checklistItems') ? $this->checklistItems : $this->checklistItems()->get();

        return $items->isEmpty() ? 0 : (int) round($items->where('is_done', true)->count() / $items->count() * 100);
    }
}
