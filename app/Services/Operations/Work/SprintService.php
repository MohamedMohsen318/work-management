<?php

declare(strict_types=1);

namespace App\Services\Operations\Work;

use App\Services\Activity\ActivityRecorder;
use App\Enums\CompleteSprintMode;
use App\Enums\SprintActivityAction;
use App\Enums\SprintStatus;
use App\Enums\TaskActivityAction;
use App\Enums\TaskStatus;
use App\Events\SprintCompleted;
use App\Services\Rules\ActiveSprintExistsException;
use App\Services\Rules\SprintStateException;
use App\Services\Rules\TeamMismatchException;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\User;
use App\Services\Reports\Percent;
use App\Services\Activity\Timeline;
use App\Services\Activity\TimelineEntry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SprintService
{
    public function __construct(protected readonly ActivityRecorder $activity, protected readonly Timeline $timeline) {}

    /** @param  array<string, mixed>  $data  name, team_id, goal, status, start_date, end_date */
    public function create(array $data, User $actor): Sprint
    {
        $status = SprintStatus::from((string) ($data['status'] ?? SprintStatus::Planned->value));

        if (! $status->acceptsTasks()) {
            throw SprintStateException::closed();
        }

        try {
            return DB::transaction(function () use ($data, $actor, $status): Sprint {
                if ($status === SprintStatus::Active) {
                    $this->assertNoActiveSprint((int) $data['team_id']);
                }

                return Sprint::query()->create([
                    'name' => $data['name'],
                    'team_id' => $data['team_id'],
                    'goal' => $data['goal'],
                    'status' => $status,
                    'start_date' => $data['start_date'],
                    'end_date' => $data['end_date'],
                    'created_by' => $actor->getKey(),
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two concurrent requests passed the check: the unique index on active_team_id has the last word.
            if (str_contains($e->getMessage(), 'active_team_id')) {
                throw new ActiveSprintExistsException((int) $data['team_id']);
            }

            throw $e;
        }
    }

    /** @param  array<string, mixed>  $data */
    public function update(Sprint $sprint, array $data, User $actor): Sprint
    {
        if ($sprint->status->isClosed()) {
            throw SprintStateException::closed();
        }

        return DB::transaction(function () use ($sprint, $data): Sprint {
            $sprint->fill(Arr::only($data, ['name', 'goal', 'start_date', 'end_date']))->save();

            return $sprint->refresh();
        });
    }

    public function activate(Sprint $sprint, User $actor): Sprint
    {
        return DB::transaction(function () use ($sprint, $actor): Sprint {
            $locked = Sprint::query()->lockForUpdate()->findOrFail($sprint->getKey());

            if ($locked->status !== SprintStatus::Planned) {
                throw SprintStateException::closed();
            }

            $this->assertNoActiveSprint($locked->team_id, except: $locked->id);

            try {
                $locked->update(['status' => SprintStatus::Active]);
            } catch (UniqueConstraintViolationException) {
                throw new ActiveSprintExistsException($locked->team_id);
            }

            $this->activity->record($locked, SprintActivityAction::SprintActivated, $actor);

            return $locked;
        });
    }

    /** Cancels the sprint; every unfinished task goes back to the backlog, except drafts, which stay where they are. */
    public function cancel(Sprint $sprint, User $actor): Sprint
    {
        return DB::transaction(function () use ($sprint, $actor): Sprint {
            $locked = Sprint::query()->lockForUpdate()->findOrFail($sprint->getKey());

            if ($locked->status->isClosed()) {
                throw SprintStateException::closed();
            }

            $returned = $locked->tasks()->unfinished()->where('status', '!=', TaskStatus::Draft->value)->update(['sprint_id' => null, 'carried_over_from_sprint_id' => $locked->id]);
            $locked->update(['status' => SprintStatus::Cancelled, 'completed_at' => now(), 'completed_by' => $actor->getKey()]);

            $this->activity->record($locked, SprintActivityAction::SprintCancelled, $actor, ['returned_to_backlog' => $returned]);

            return $locked;
        });
    }

    /**
     * Completes an active sprint and decides what happens to its unfinished tasks. Everything happens in one
     * transaction with the sprint row locked: either the whole hand-over succeeds or nothing changes.
     *
     * @return array{completed:int,cancelled:int,unfinished:int}
     */
    public function complete(Sprint $sprint, CompleteSprintMode $mode, ?int $destinationId, User $actor): array
    {
        $summary = DB::transaction(function () use ($sprint, $mode, $destinationId, $actor): array {
            $locked = Sprint::query()->lockForUpdate()->findOrFail($sprint->getKey());

            if ($locked->status !== SprintStatus::Active) {
                throw SprintStateException::notActive();
            }

            // A draft is not work yet: it is neither carried over nor counted as unfinished, it stays where it is.
            $unfinishedTasks = fn () => $locked->tasks()->unfinished()->where('status', '!=', TaskStatus::Draft->value);
            $destination = null;

            // The destination sprint is locked before any task row (lock order, see lockAcceptingSprint()). Nothing can
            // enter $locked while we hold it, so this plain check can only go from "some" to "none", never the other way.
            if ($mode === CompleteSprintMode::NextSprint && $unfinishedTasks()->exists()) {
                $destination = $this->resolveDestination($locked, $destinationId);
            }

            $unfinished = $unfinishedTasks()->lockForUpdate()->get();

            if ($mode === CompleteSprintMode::NextSprint && $destination === null && $unfinished->isNotEmpty()) {
                throw SprintStateException::destinationRequired(); // a task was reopened between the check and the lock: retry
            }

            foreach ($unfinished as $task) {
                $reason = $task->status === TaskStatus::Blocked && $task->blocked_reason
                    ? $task->blocked_reason
                    : __('sprints.carry_reason', ['status' => $task->status->label()]);

                $task->update([
                    'sprint_id' => $destination?->id,
                    'carried_over_from_sprint_id' => $locked->id,
                    'carry_over_reason' => $reason,
                ]);

                $this->activity->record($task, $destination ? TaskActivityAction::MovedToSprint : TaskActivityAction::MovedToBacklog, $actor, [
                    'from_sprint' => $locked->name, 'to_sprint' => $destination?->name, 'reason' => $reason,
                    'sprint_id' => $destination?->id,
                ]);
            }

            $counts = $locked->tasks()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $summary = [
                'completed' => (int) ($counts[TaskStatus::Completed->value] ?? 0),
                'cancelled' => (int) ($counts[TaskStatus::Cancelled->value] ?? 0),
                'unfinished' => $unfinished->count(),
            ];

            $locked->update(['status' => SprintStatus::Completed, 'completed_at' => now(), 'completed_by' => $actor->getKey()]);

            $this->activity->record($locked, SprintActivityAction::SprintCompleted, $actor, $summary + [
                'mode' => $mode->value, 'destination' => $destination?->name,
            ]);

            SprintCompleted::dispatch($locked, $actor, $summary);

            return $summary;
        });

        Log::channel('domain')->info('Sprint completed', ['sprint_id' => $sprint->id, 'mode' => $mode->value, 'actor_id' => $actor->getKey()] + $summary);

        return $summary;
    }

    /**
     * The sprints list: only the rows the viewer may see, active first, with the filters of the query string applied.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(User $viewer, array $filters, int $perPage = 10): LengthAwarePaginator
    {
        return Sprint::query()->visibleTo($viewer)->filter($filters)
            ->with(['team', 'creator'])
            ->withCount([
                'tasks' => fn ($q) => $q->whereNotIn('status', array_map(fn (TaskStatus $s): string => $s->value, self::excludedFromProgress())),
                'tasks as completed_tasks_count' => fn ($q) => $q->where('status', TaskStatus::Completed->value),
                'tasks as overdue_tasks_count' => fn ($q) => $q->overdue()->whereNotIn('status', array_map(fn (TaskStatus $s): string => $s->value, self::excludedFromProgress())),
            ])
            ->orderByRaw("case status when 'active' then 0 when 'planned' then 1 else 2 end")->latest('start_date')
            ->paginate($perPage)->withQueryString();
    }

    /**
     * Blocked tasks that sit inside a sprint, newest block first, limited to what the viewer may see (the list on the sprints page).
     *
     * @return Collection<int, Task>
     */
    public function blockedTasks(User $viewer, int $limit = 8): Collection
    {
        return Task::query()->where('status', TaskStatus::Blocked->value)->whereNotNull('sprint_id')->visibleTo($viewer)
            ->whereHas('sprint', fn ($s) => $s->visibleTo($viewer))
            ->with(['sprint', 'team', 'assignees'])->latest('blocked_at')->limit($limit)->get();
    }

    /**
     * Data for the "Complete sprint" dialog (counts + unfinished tasks + suggested destination).
     *
     * @return array{total:int,completed:int,cancelled:int,unfinished:Collection<int,Task>,destinations:Collection<int,Sprint>}
     */
    public function completionPreview(Sprint $sprint): array
    {
        $tasks = $sprint->tasks()->with('assignees')->get();

        return [
            'total' => $tasks->reject(fn (Task $t): bool => in_array($t->status, self::excludedFromProgress(), true))->count(),
            'completed' => $tasks->where('status', TaskStatus::Completed)->count(),
            'cancelled' => $tasks->where('status', TaskStatus::Cancelled)->count(),
            'draft' => $tasks->where('status', TaskStatus::Draft)->count(),
            'unfinished' => $tasks->filter(fn (Task $t): bool => $t->status->isOpen() && $t->status !== TaskStatus::Draft)->values(),
            'destinations' => Sprint::query()->acceptingTasks()->where('team_id', $sprint->team_id)->whereKeyNot($sprint->id)->orderBy('start_date')->get(),
        ];
    }

    /**
     * Sprints per status inside the viewer's scope (the cards of the sprints list).
     *
     * @return array<string, int>
     */
    public function statusCounts(User $viewer): array
    {
        $counts = Sprint::query()->visibleTo($viewer)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(SprintStatus::cases())->mapWithKeys(fn (SprintStatus $s): array => [$s->value => (int) ($counts[$s->value] ?? 0)])->all();
    }

    /**
     * Numbers and lists behind the sprint details page and the dashboard card.
     *
     * Sprint Progress = completed / counted tasks, where the counted tasks are the sprint's real work: drafts and
     * cancelled tasks stay in the task list but are never counted (see progress()). It answers "where is the sprint now".
     * It is not the report's Delivery Rate, which divides by everything the sprint committed to, carried-over tasks included.
     *
     * @return array<string, mixed>
     */
    public function overview(Sprint $sprint, ?User $viewer = null): array
    {
        $tasks = $sprint->tasks()->when($viewer, fn ($q, User $v) => $q->visibleTo($v))->with(['assignees', 'checklistItems'])->orderBy('id')->get();
        $progress = $this->progress($tasks);

        return [
            'tasks' => $tasks,
            'stats' => $progress['stats'],
            'workload' => $progress['workload'],
            'blocked' => $tasks->where('status', TaskStatus::Blocked)->values(),
        ];
    }

    /**
     * The statuses that are listed in a sprint but never counted in its progress.
     *
     * @return list<TaskStatus>
     */
    public static function excludedFromProgress(): array
    {
        return [TaskStatus::Draft, TaskStatus::Cancelled];
    }

    /**
     * The single definition of Sprint Progress. Counted tasks = every task except drafts and cancelled ones, so
     * not_started + in_progress + blocked + completed = total (to_do | in_progress + ready_for_review | blocked | completed).
     * draft and cancelled are reported next to it, never inside it.
     *
     * @param  Collection<int, Task>  $tasks  the sprint's tasks, assignees loaded
     * @return array{stats: array<string, int>, workload: Collection<int, array<string, mixed>>}
     */
    public function progress(Collection $tasks): array
    {
        $counted = $tasks->reject(fn (Task $t): bool => in_array($t->status, self::excludedFromProgress(), true))->values();
        $total = $counted->count();
        $count = fn (TaskStatus $s): int => $counted->where('status', $s)->count();
        $done = $count(TaskStatus::Completed);

        $workload = $counted->flatMap(fn (Task $t) => $t->assignees->map(fn (User $u) => ['user' => $u, 'task' => $t]))
            ->groupBy(fn (array $row): int => $row['user']->id)
            ->map(function (Collection $rows): array {
                $assigned = $rows->count();
                $completed = $rows->filter(fn (array $r): bool => $r['task']->status === TaskStatus::Completed)->count();

                return ['user' => $rows->first()['user'], 'assigned' => $assigned, 'completed' => $completed, 'percent' => (int) Percent::of($completed, $assigned, 0)];
            })->sortByDesc('assigned')->values();

        return [
            'stats' => [
                'total' => $total,
                'completed' => $done,
                'in_progress' => $count(TaskStatus::InProgress) + $count(TaskStatus::ReadyForReview),
                'blocked' => $count(TaskStatus::Blocked),
                'overdue' => $counted->filter(fn (Task $t): bool => $t->isOverdue())->count(),
                'not_started' => $count(TaskStatus::ToDo),
                'percent' => (int) Percent::of($done, $total, 0),
                'draft' => $tasks->where('status', TaskStatus::Draft)->count(),
                'cancelled' => $tasks->where('status', TaskStatus::Cancelled)->count(),
            ],
            'workload' => $workload,
        ];
    }

    /**
     * The latest entries of the sprint's activity feed (the card on the sprint details page), newest first.
     *
     * @return Collection<int, TimelineEntry>
     */
    public function recentActivity(Sprint $sprint, int $limit = 8): Collection
    {
        return $this->timeline->forSprint($sprint, $limit);
    }

    /**
     * Locks the sprint row and proves, on the locked row, that it can receive a task of $teamId.
     *
     * LOCK ORDER (every write path follows it): sprint row first, task rows second. Never the other way round.
     * A sprint can only change status (complete, cancel, activate) while holding its row lock, and a task can only be
     * written into a sprint while holding the same lock, so the two are serialised: a task that arrives while the
     * sprint is being closed waits, then sees "completed"/"cancelled" on the locked row and is refused, instead of
     * being stranded inside a closed sprint. Task-then-sprint would deadlock against complete()/cancel(), which hold
     * the sprint and then lock its tasks. When a path needs two sprints (complete() and its destination) it locks the
     * sprint being closed first, then the destination, and only then the tasks. Moving a task OUT of a sprint takes no
     * sprint lock: it cannot put anything into a closed sprint.
     *
     * Call it inside the transaction that writes the task.
     *
     * @throws SprintStateException the sprint does not exist, or is completed or cancelled
     * @throws TeamMismatchException the sprint belongs to another team than $teamId
     */
    public function lockAcceptingSprint(int $sprintId, int $teamId, string $reference = ''): Sprint
    {
        $sprint = Sprint::query()->lockForUpdate()->find($sprintId) ?? throw SprintStateException::invalidDestination();

        $this->assertAcceptsTask($sprint, $teamId, $reference);

        return $sprint;
    }

    /** Throws unless $sprint can receive a task that belongs to $teamId. */
    public function assertAcceptsTask(Sprint $sprint, int $teamId, string $reference = ''): void
    {
        if (! $sprint->status->acceptsTasks()) {
            throw SprintStateException::closed();
        }

        if ($sprint->team_id !== $teamId) {
            throw new TeamMismatchException($reference);
        }
    }

    protected function assertNoActiveSprint(int $teamId, ?int $except = null): void
    {
        $existing = Sprint::query()->active()->where('team_id', $teamId)->when($except, fn ($q, int $id) => $q->whereKeyNot($id))->first();

        if ($existing !== null) {
            throw new ActiveSprintExistsException($teamId, $existing);
        }
    }

    protected function resolveDestination(Sprint $current, ?int $destinationId): Sprint
    {
        if ($destinationId === null) {
            throw SprintStateException::destinationRequired();
        }

        $destination = Sprint::query()->lockForUpdate()->find($destinationId);

        if ($destination === null || $destination->id === $current->id || $destination->team_id !== $current->team_id || ! $destination->status->acceptsTasks()) {
            throw SprintStateException::invalidDestination();
        }

        return $destination;
    }
}
