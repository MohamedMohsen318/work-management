<?php

declare(strict_types=1);

namespace App\Services\Operations\Work;

use App\Enums\TaskActivityAction;
use App\Enums\TaskStatus;
use App\Events\UserAssigned;
use App\Events\WorkItemPriorityChanged;
use App\Events\WorkItemStatusChanged;
use App\Models\ChecklistItem;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Activity\ActivityRecorder;
use App\Services\AttachmentService;
use App\Services\Content\RichText;
use App\Services\LinkService;
use App\Services\Rules\InvalidStatusTransitionException;
use App\Services\Rules\SprintStateException;
use App\Services\Rules\TaskStateException;
use App\Services\Rules\TeamMismatchException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class TaskService
{
    public function __construct(
        protected readonly ActivityRecorder $activity,
        protected readonly AttachmentService $attachments,
        protected readonly LinkService $links,
        protected readonly SprintService $sprints,
        protected readonly TaskTeamGuard $guard,
    ) {}

    /**
     * The tasks list: only the rows the viewer may see, with the filters of the query string applied.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(User $viewer, array $filters, int $perPage = 10): LengthAwarePaginator
    {
        return Task::query()
            ->visibleTo($viewer)
            ->filter($filters)
            ->with(['sprint', 'assignees', 'checklistItems'])
            ->latest('updated_at')->latest('id')
            ->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data  title, description, priority, team_id, sprint_id, ticket_id, due_date, assignee_ids, checklist (list of titles), links
     * @param  list<UploadedFile>  $files
     */
    public function create(array $data, User $actor, array $files = []): Task
    {
        $storedPaths = [];

        try {
            $task = DB::transaction(function () use ($data, $actor, $files, &$storedPaths): Task {
                $this->guard->assertCanUseTeam($actor, (int) $data['team_id']);
                $this->guard->assertCanAssign($actor, (int) $data['team_id'], Arr::wrap($data['assignee_ids'] ?? []));

                if (filled($data['ticket_id'] ?? null)) {
                    $ticket = Ticket::query()->find((int) $data['ticket_id']);

                    if ($ticket instanceof Ticket) {
                        $this->guard->assertSameTeamAsTicket((int) $data['team_id'], $ticket);
                    }
                }

                if (! empty($data['sprint_id'])) {
                    $this->guard->assertCanPlanSprint($actor);
                }

                $sprint = filled($data['sprint_id'] ?? null)
                    ? $this->sprints->lockAcceptingSprint((int) $data['sprint_id'], (int) $data['team_id'], (string) $data['title'])
                    : null;

                $task = Task::query()->create([
                    'reference' => 'TMP-'.Str::random(12),
                    'title' => $data['title'],
                    'description' => RichText::sanitize($data['description'] ?? null),
                    'status' => empty($data['is_draft']) ? TaskStatus::ToDo : TaskStatus::Draft,
                    'points' => $data['points'] ?? TaskInsightService::DEFAULT_POINTS,
                    'priority' => $data['priority'],
                    'team_id' => $data['team_id'],
                    'sprint_id' => $sprint?->id,
                    'ticket_id' => $data['ticket_id'] ?? null,
                    'due_date' => $data['due_date'] ?? null,
                    'created_by' => $actor->getKey(),
                ]);

                $task->forceFill(['reference' => 'TSK-'.(1000 + $task->id)])->saveQuietly();

                $this->syncAssignees($task, Arr::wrap($data['assignee_ids'] ?? []), $actor);

                foreach (array_values(array_filter(Arr::wrap($data['checklist'] ?? []), fn ($t) => is_string($t) && trim($t) !== '')) as $position => $title) {
                    $task->checklistItems()->create(['title' => trim($title), 'position' => $position]);
                }

                $this->links->addMany($task, Arr::wrap($data['links'] ?? []), $actor);

                foreach ($this->attachments->storeMany($files, $task, $actor) as $attachment) {
                    $storedPaths[] = $attachment->path;
                }

                return $task;
            });
        } catch (Throwable $e) {
            $this->attachments->purgePaths($storedPaths);

            throw $e;
        }

        return $task->refresh();
    }

    /**
     * @param  array<string, mixed>  $data  any of: title, description, priority, due_date, team_id, sprint_id, status, blocked_reason, assignee_ids, checklist
     */
    public function update(Task $task, array $data, User $actor): Task
    {
        return DB::transaction(function () use ($task, $data, $actor): Task {
            // Lock order: sprint, then task. See SprintService::lockAcceptingSprint().
            $sprint = null;

            if (filled($data['sprint_id'] ?? null)) {
                $teamId = array_key_exists('team_id', $data)
                    ? (int) $data['team_id']
                    : (int) (Task::query()->whereKey($task->getKey())->value('team_id') ?? $task->team_id);

                $sprint = $this->sprints->lockAcceptingSprint((int) $data['sprint_id'], $teamId, $task->reference);
            }

            $locked = Task::query()->lockForUpdate()->findOrFail($task->getKey());
            $oldPriority = $locked->priority;
            $oldSprintId = $locked->sprint_id;

            if (array_key_exists('description', $data)) {
                $data['description'] = RichText::sanitize($data['description']);
            }

            if (array_key_exists('team_id', $data) && (int) $data['team_id'] !== (int) $locked->team_id) {
                $this->guard->assertCanChangeTeam($actor);
            }

            $locked->fill(Arr::only($data, ['title', 'description', 'priority', 'due_date', 'team_id', 'points']));

            if (array_key_exists('sprint_id', $data)) {
                // The team was read before the task was locked: check it again on the locked task (the sprint is still locked by us).
                if ($sprint !== null) {
                    $this->sprints->assertAcceptsTask($sprint, (int) $locked->team_id, $locked->reference);
                }

                $locked->sprint_id = $sprint?->id;
            } elseif ($locked->isDirty('team_id') && $locked->sprint_id !== null) {
                throw new TeamMismatchException($locked->reference); // moving a sprint task to another team is not allowed
            }

            $locked->save();

            if ($locked->sprint_id !== $oldSprintId) {
                $this->activity->record($locked, $locked->sprint_id ? TaskActivityAction::MovedToSprint : TaskActivityAction::MovedToBacklog, $actor, [
                    'to_sprint' => $locked->sprint?->name, 'sprint_id' => $locked->sprint_id,
                ]);
            }

            if ($locked->priority !== $oldPriority) {
                $this->activity->record($locked, TaskActivityAction::PriorityChanged, $actor, ['from' => $oldPriority->value, 'to' => $locked->priority->value]);
                WorkItemPriorityChanged::dispatch($locked, $oldPriority->value, $locked->priority->value, $actor);
            }

            if (isset($data['status'])) {
                $this->applyStatus($locked, TaskStatus::from((string) $data['status']), $data['blocked_reason'] ?? null, $actor);
            }

            if (array_key_exists('assignee_ids', $data)) {
                $this->guard->assertCanAssign($actor, (int) $locked->team_id, Arr::wrap($data['assignee_ids']), $locked->assignees()->pluck('users.id')->all());
                $this->syncAssignees($locked, Arr::wrap($data['assignee_ids']), $actor);
            }

            if (array_key_exists('checklist', $data)) {
                $this->syncChecklist($locked, Arr::wrap($data['checklist']), $actor);
            }

            return $locked->refresh();
        });
    }

    public function changeStatus(Task $task, TaskStatus $to, User $actor, ?string $blockedReason = null): Task
    {
        return DB::transaction(function () use ($task, $to, $actor, $blockedReason): Task {
            $locked = Task::query()->lockForUpdate()->findOrFail($task->getKey());
            $this->applyStatus($locked, $to, $blockedReason, $actor);

            return $locked;
        });
    }

    /**
     * Moves a stalled task (blocked, inside a sprint) to another sprint, or back to the backlog when $destination is null.
     * The move itself is update(['sprint_id' => ...]): same team / open sprint rules, same moved_to_sprint / moved_to_backlog log.
     * The status stays "Blocked".
     */
    public function moveStalled(Task $task, ?Sprint $destination, User $actor): Task
    {
        return DB::transaction(function () use ($task, $destination, $actor): Task {
            // Lock order: sprint, then task. See SprintService::lockAcceptingSprint().
            if ($destination !== null) {
                $teamId = (int) (Task::query()->whereKey($task->getKey())->value('team_id') ?? $task->team_id);
                $this->sprints->lockAcceptingSprint($destination->id, $teamId, $task->reference);
            }

            $locked = Task::query()->lockForUpdate()->findOrFail($task->getKey());

            if ($locked->status !== TaskStatus::Blocked || $locked->sprint_id === null) {
                throw TaskStateException::notStalled($locked->reference);
            }

            if ($destination !== null && $destination->id === $locked->sprint_id) {
                throw SprintStateException::invalidDestination();
            }

            return $this->update($locked, ['sprint_id' => $destination?->id], $actor);
        });
    }

    /** "Mark as complete": finishes the task and ticks every checklist item. */
    public function complete(Task $task, User $actor): Task
    {
        return DB::transaction(function () use ($task, $actor): Task {
            $locked = Task::query()->lockForUpdate()->findOrFail($task->getKey());
            $this->applyStatus($locked, TaskStatus::Completed, null, $actor);
            $locked->checklistItems()->where('is_done', false)->update(['is_done' => true, 'completed_at' => now()]);

            return $locked;
        });
    }

    public function addChecklistItem(Task $task, string $title, User $actor): ChecklistItem
    {
        return DB::transaction(function () use ($task, $title, $actor): ChecklistItem {
            $item = $task->checklistItems()->create(['title' => $title, 'position' => (int) $task->checklistItems()->max('position') + 1]);
            $this->activity->record($task, TaskActivityAction::ChecklistUpdated, $actor, ['added' => $title]);

            return $item;
        });
    }

    public function toggleChecklistItem(ChecklistItem $item, bool $done, User $actor): ChecklistItem
    {
        return DB::transaction(function () use ($item, $done, $actor): ChecklistItem {
            $item->update(['is_done' => $done, 'completed_at' => $done ? now() : null]);
            $this->activity->record($item->task, TaskActivityAction::ChecklistUpdated, $actor, ['item' => $item->title, 'done' => $done]);

            return $item;
        });
    }

    public function removeChecklistItem(ChecklistItem $item, User $actor): void
    {
        DB::transaction(function () use ($item, $actor): void {
            $this->activity->record($item->task, TaskActivityAction::ChecklistUpdated, $actor, ['removed' => $item->title]);
            $item->delete();
        });
    }

    /** Blocked tasks that sit inside a sprint, oldest stall first (the "stalled" screen). */
    public function stalled(User $viewer, int $perPage = 15): LengthAwarePaginator
    {
        return Task::query()
            ->visibleTo($viewer)
            ->where('status', TaskStatus::Blocked->value)
            ->whereNotNull('sprint_id')
            ->with(['sprint', 'team', 'assignees'])
            ->oldest('blocked_at')
            ->paginate($perPage);
    }

    public function delete(Task $task): void
    {
        DB::transaction(fn () => $task->delete());
    }

    protected function applyStatus(Task $task, TaskStatus $to, ?string $blockedReason, User $actor): void
    {
        $from = $task->status;

        if ($from === $to) {
            if ($to === TaskStatus::Blocked && $blockedReason !== null) {
                $task->update(['blocked_reason' => $blockedReason]);
            }

            return;
        }

        if (! $from->canTransitionTo($to)) {
            throw new InvalidStatusTransitionException($from, $to, __('task_planning.exceptions.invalid_transition', ['from' => $from->label(), 'to' => $to->label()]));
        }

        $task->status = $to;
        if ($to === TaskStatus::Blocked) {
            $task->blocked_reason = $blockedReason;
        }
        $task->save(); // TaskObserver keeps completed_at / blocked_at consistent

        $this->activity->record($task, $to === TaskStatus::Completed ? TaskActivityAction::Completed : TaskActivityAction::StatusChanged, $actor, [
            'from' => $from->value, 'to' => $to->value, 'reason' => $blockedReason,
            ...$this->completionSnapshot($task, $to),
        ]);

        WorkItemStatusChanged::dispatch($task, $from->value, $to->value, $actor);
    }

    /**
     * Who was assigned when the task was completed. Written into the task_completed log so reports credit the people
     * who held the task at that moment, not whoever is assigned today.
     *
     * @return array{assignees?: list<array{id: int, name: string}>}
     */
    protected function completionSnapshot(Task $task, TaskStatus $to): array
    {
        if ($to !== TaskStatus::Completed) {
            return [];
        }

        return ['assignees' => $task->assignees()->orderBy('users.id')->get(['users.id', 'users.name'])
            ->map(static fn (User $u): array => ['id' => (int) $u->id, 'name' => (string) $u->name])->values()->all()];
    }

    /** @param list<int|string> $ids */
    protected function syncAssignees(Task $task, array $ids, User $actor): void
    {
        $changes = $task->assignees()->sync($ids);

        if ($changes['attached'] === [] && $changes['detached'] === []) {
            return;
        }

        $this->activity->record($task, TaskActivityAction::AssigneesChanged, $actor, [
            'added' => User::query()->whereIn('id', $changes['attached'])->pluck('name')->all(),
            'removed' => User::query()->withTrashed()->whereIn('id', $changes['detached'])->pluck('name')->all(),
        ]);

        User::query()->whereIn('id', $changes['attached'])->get()->each(
            fn (User $assignee) => UserAssigned::dispatch($task, $assignee, $actor),
        );
    }

    /**
     * Replace the checklist with the submitted one (matching existing rows by id).
     *
     * @param  list<array{id?: int|string|null, title?: string|null, is_done?: mixed}>  $items
     */
    protected function syncChecklist(Task $task, array $items, User $actor): void
    {
        $existing = $task->checklistItems()->get()->keyBy('id');
        $keep = [];

        foreach (array_values($items) as $position => $row) {
            $title = trim((string) ($row['title'] ?? ''));

            if ($title === '') {
                continue;
            }

            $done = filter_var($row['is_done'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $item = isset($row['id']) ? $existing->get((int) $row['id']) : null;

            $attributes = ['title' => $title, 'position' => $position, 'is_done' => $done, 'completed_at' => $done ? ($item?->completed_at ?? now()) : null];

            if ($item !== null) {
                $item->update($attributes);
            } else {
                $item = $task->checklistItems()->create($attributes);
            }

            $keep[] = $item->id;
        }

        $removed = $existing->keys()->diff($keep);
        $task->checklistItems()->whereIn('id', $removed->all())->delete();

        $this->activity->record($task, TaskActivityAction::ChecklistUpdated, $actor, ['items' => count($keep), 'removed' => $removed->count()]);
    }
}
