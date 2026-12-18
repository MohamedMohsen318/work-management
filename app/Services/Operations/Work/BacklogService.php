<?php

declare(strict_types=1);

namespace App\Services\Operations\Work;

use App\Services\Activity\ActivityRecorder;
use App\Enums\Priority;
use App\Enums\TaskActivityAction;
use App\Services\Rules\SprintStateException;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class BacklogService
{
    public function __construct(
        private readonly ActivityRecorder $activity,
        private readonly SprintService $sprints,
    ) {}

    /**
     * Moves backlog tasks into a sprint. Rules: tasks must be in the backlog, the sprint must still accept tasks
     * and (the key business rule) the sprint must belong to the same team as every task.
     *
     * Lock order: sprint, then tasks. See SprintService::lockAcceptingSprint().
     *
     * @param  list<int>  $taskIds
     */
    public function moveToSprint(array $taskIds, int $sprintId, User $actor): int
    {
        return DB::transaction(function () use ($taskIds, $sprintId, $actor): int {
            $sprint = Sprint::query()->lockForUpdate()->findOrFail($sprintId);
            $tasks = Task::query()->backlog()->whereIn('id', $taskIds)->lockForUpdate()->get();

            if ($tasks->count() !== count(array_unique($taskIds))) {
                throw SprintStateException::invalidDestination(); // some tasks are no longer in the backlog
            }

            foreach ($tasks as $task) {
                $this->sprints->assertAcceptsTask($sprint, $task->team_id, $task->reference);
            }

            foreach ($tasks as $task) {
                $task->update(['sprint_id' => $sprint->id]);
                $this->activity->record($task, TaskActivityAction::MovedToSprint, $actor, ['to_sprint' => $sprint->name, 'sprint_id' => $sprint->getKey()]);
            }

            return $tasks->count();
        });
    }

    public function returnToBacklog(Task $task, User $actor): Task
    {
        return DB::transaction(function () use ($task, $actor): Task {
            $from = $task->sprint?->name;
            $task->update(['sprint_id' => null]);
            $this->activity->record($task, TaskActivityAction::MovedToBacklog, $actor, ['from_sprint' => $from]);

            return $task;
        });
    }

    /** @return array{total:int,critical:int,unassigned:int,overdue:int} */
    public function stats(?User $viewer = null): array
    {
        $backlog = fn () => Task::query()->when($viewer, fn ($q, User $v) => $q->visibleTo($v))->backlog();

        return [
            'total' => $backlog()->unfinished()->count(),
            'critical' => $backlog()->unfinished()->whereIn('priority', [Priority::Critical->value])->count(),
            'unassigned' => $backlog()->unfinished()->whereDoesntHave('assignees')->count(),
            'overdue' => $backlog()->overdue()->count(),
        ];
    }
}
