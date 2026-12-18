<?php

declare(strict_types=1);

namespace App\Observers;

use App\Services\Activity\ActivityRecorder;
use App\Enums\TaskActivityAction;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Services\Activity\ActivityDiff;

class TaskObserver
{
    private const AUDITED = ['title', 'description', 'due_date', 'team_id'];

    public function __construct(private readonly ActivityRecorder $activity) {}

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
        $this->activity->record($task, TaskActivityAction::Created, null, ['reference' => $task->reference, 'title' => $task->title]);
    }

    public function updated(Task $task): void
    {
        $changes = ActivityDiff::changes($task, self::AUDITED);

        if ($changes !== []) {
            $this->activity->record($task, TaskActivityAction::Updated, null, ['changes' => $changes]);
        }
    }

    public function deleted(Task $task): void
    {
        $this->activity->record($task, TaskActivityAction::Deleted, null, ['reference' => $task->reference]);
    }
}
