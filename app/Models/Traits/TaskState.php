<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\Task;

trait TaskState
{
    public function isBacklog(): bool
    {
        return $this->sprint_id === null;
    }

    public function isStalled(): bool
    {
        return $this->status->isStalled($this->sprint_id);
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->due_date !== null && strcmp($this->due_date->toDateString(), Task::dueDay()) < 0;
    }

    public function checklistPercent(): int
    {
        $items = $this->relationLoaded('checklistItems') ? $this->checklistItems : $this->checklistItems()->get();

        return $items->isEmpty() ? 0 : (int) round($items->where('is_done', true)->count() / $items->count() * 100);
    }
}
