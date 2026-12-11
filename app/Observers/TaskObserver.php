<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\ActivityEvent;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Services\ActivityLogService;

class TaskObserver
{
    private const AUDITED = ['title', 'description', 'due_date', 'team_id'];

    public function __construct(private readonly ActivityLogService $activity) {}

    /** Keeps the derived timestamps consistent no matter how the status was changed. */
    public function saving(Task $task): void
    {
        if (! $task->isDirty('status')) {
            return;
        }

        if ($task->status === TaskStatus::Completed) {
            $task->completed_at ??= now();
        } else {
            $task->completed_at = null;
        }

        if ($task->status === TaskStatus::Blocked) {
            $task->blocked_at ??= now();
        } else {
            $task->blocked_at = null;
            $task->blocked_reason = null;
        }
    }

    public function created(Task $task): void
    {
        $this->activity->log($task, ActivityEvent::Created, ['reference' => $task->reference, 'title' => $task->title]);
    }

    public function updated(Task $task): void
    {
        $this->activity->logChanges($task, self::AUDITED);
    }

    public function deleted(Task $task): void
    {
        $this->activity->log($task, ActivityEvent::Deleted, ['reference' => $task->reference]);
    }
}
