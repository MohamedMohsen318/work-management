<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\TaskStatus;
use App\Models\ChecklistItem;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\User;
use App\Services\Reports\Percent;
use App\Services\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/** The sprint report: one sprint, compared with another (by default the team's previous one). */
final class SprintReport
{
    public function __construct(private readonly ReportClock $clock) {}

    /** @return array<string, mixed> `['sprint' => null]` when there is no sprint to report on */
    public function build(ReportFilters $f, ?User $viewer = null): array
    {
        $sprint = $this->selected($f, $viewer);

        if ($sprint === null) {
            return ['sprint' => null];
        }

        $compare = $f->compareSprintId
            ? $this->visible($viewer)->find($f->compareSprintId)
            : $this->visible($viewer)->where('team_id', $sprint->team_id)->where('start_date', '<', $sprint->start_date)->orderByDesc('start_date')->first();

        $metrics = $this->metrics($sprint, $f->assigneeId);
        $before = $compare ? $this->metrics($compare, $f->assigneeId) : null;
        $diff = fn (string $key): ?string => $before ? Percent::change($metrics[$key], $before[$key]) : null;

        return [
            'sprint' => $sprint->load('team'),
            'compare' => $compare,
            'kpis' => [
                'committed' => ['value' => $metrics['committed'], 'delta' => $diff('committed'), 'previous' => $before['committed'] ?? null],
                'completed' => ['value' => $metrics['completed'], 'delta' => $diff('completed'), 'previous' => $before['completed'] ?? null],
                'completion_rate' => ['value' => $metrics['rate'], 'delta' => $before ? ReportMetrics::points($metrics['rate'], $before['rate']) : null, 'previous' => $before['rate'] ?? null],
                'carried' => ['value' => $metrics['carried'], 'delta' => $diff('carried'), 'previous' => $before['carried'] ?? null],
                'blocked' => ['value' => $metrics['blocked'], 'delta' => $diff('blocked'), 'previous' => $before['blocked'] ?? null],
                'checklist' => ['value' => $metrics['checklist'], 'delta' => $before ? ReportMetrics::points($metrics['checklist'], $before['checklist']) : null, 'previous' => $before['checklist'] ?? null],
            ],
            'velocity' => $this->velocity($sprint, $f->assigneeId),
            'burndown' => $this->burndown($sprint, $metrics['committed'], $f->assigneeId),
            'current' => ['done' => $metrics['completed'], 'total' => $metrics['committed'], 'percent' => $metrics['rate']],
            'forecast' => ReportMetrics::forecast($metrics['committed'], $metrics['completed'], $sprint->start_date, $sprint->durationInDays(), $sprint->status->isClosed(), $this->clock->now()),
            'delivery' => $this->delivery($sprint, $f->assigneeId),
            'carry_over' => $this->assignedTo(Task::query(), $f->assigneeId)->where('carried_over_from_sprint_id', $sprint->id)->with(['assignees', 'sprint'])->orderBy('id')->get(),
        ];
    }

    /**
     * The sprints this viewer may report on: the same visibleTo scope the sprints screen uses, so a query string can
     * never name a sprint of another team.
     *
     * @return Builder<Sprint>
     */
    private function visible(?User $viewer): Builder
    {
        $query = Sprint::query();

        return $viewer === null ? $query : $query->visibleTo($viewer);
    }

    private function selected(ReportFilters $f, ?User $viewer): ?Sprint
    {
        if ($f->sprintId) {
            return $this->visible($viewer)->find($f->sprintId);
        }

        return $this->visible($viewer)->when($f->teamId !== null, fn ($q) => $q->where('team_id', $f->teamId))
            ->orderByRaw("case status when 'active' then 0 when 'completed' then 1 else 2 end")->orderByDesc('start_date')->first();
    }

    /** @return array{committed:int,completed:int,rate:float,carried:int,blocked:int,checklist:float} */
    private function metrics(Sprint $sprint, ?int $assigneeId = null): array
    {
        $tasks = $this->assignedTo($sprint->tasks(), $assigneeId)->get(['id', 'status']);
        $carried = $this->assignedTo(Task::query(), $assigneeId)->where('carried_over_from_sprint_id', $sprint->id)->count();
        $committed = $tasks->count() + $this->assignedTo(Task::query(), $assigneeId)->where('carried_over_from_sprint_id', $sprint->id)->whereNull('sprint_id')->count()
            + $this->assignedTo(Task::query(), $assigneeId)->where('carried_over_from_sprint_id', $sprint->id)->where('sprint_id', '!=', $sprint->id)->count();
        $completed = $tasks->where('status', TaskStatus::Completed)->count();

        $items = ChecklistItem::query()->whereIn('task_id', $tasks->pluck('id'))->get(['is_done']);

        return [
            'committed' => $committed,
            'completed' => $completed,
            'rate' => Percent::of($completed, $committed),
            'carried' => $carried,
            'blocked' => $tasks->where('status', TaskStatus::Blocked)->count(),
            'checklist' => Percent::of($items->where('is_done', true)->count(), $items->count()),
        ];
    }

    /** @return array{labels: list<string>, completed: list<int>, committed: list<int>} the team's last six sprints up to this one */
    private function velocity(Sprint $sprint, ?int $assigneeId): array
    {
        $sprints = Sprint::query()->where('team_id', $sprint->team_id)->where('start_date', '<=', $sprint->start_date)->orderByDesc('start_date')->limit(6)->get()->reverse()->values();
        $metrics = $sprints->map(fn (Sprint $s): array => $this->metrics($s, $assigneeId));

        return ['labels' => $sprints->pluck('name')->all(), 'completed' => $metrics->pluck('completed')->all(), 'committed' => $metrics->pluck('committed')->all()];
    }

    /** @return array{labels: list<string>, actual: list<int>, ideal: list<float>} */
    private function burndown(Sprint $sprint, int $committed, ?int $assigneeId): array
    {
        $done = $this->assignedTo($sprint->tasks(), $assigneeId)->whereNotNull('completed_at')->get(['completed_at']);
        $closedAt = $sprint->status->isClosed() ? $sprint->completed_at : null;

        return ReportMetrics::burndown($sprint->start_date, $sprint->end_date, $committed, $done->pluck('completed_at')->all(), $closedAt, $this->clock->now());
    }

    /** @return Collection<int, array{user: User, committed:int, completed:int, rate: float, carried:int, blocked:int}> */
    private function delivery(Sprint $sprint, ?int $assigneeId): Collection
    {
        $tasks = $this->assignedTo(Task::query(), $assigneeId)->where(fn ($q) => $q->where('sprint_id', $sprint->id)->orWhere('carried_over_from_sprint_id', $sprint->id))->with('assignees')->get();

        /** @var Collection<int, Task> $tasks */
        return $tasks->flatMap(fn (Task $t) => $t->assignees->when($assigneeId, fn ($c) => $c->where('id', $assigneeId))->map(fn ($u) => ['user' => $u, 'task' => $t]))
            ->groupBy(fn (array $r): int => $r['user']->id)
            ->map(function (Collection $rows) use ($sprint): array {
                $committed = $rows->count();
                $completed = $rows->filter(fn (array $r): bool => $r['task']->status === TaskStatus::Completed && $r['task']->sprint_id === $sprint->id)->count();

                return [
                    'user' => $rows->first()['user'],
                    'committed' => $committed,
                    'completed' => $completed,
                    'rate' => Percent::of($completed, $committed),
                    'carried' => $rows->filter(fn (array $r): bool => $r['task']->carried_over_from_sprint_id === $sprint->id)->count(),
                    'blocked' => $rows->filter(fn (array $r): bool => $r['task']->status === TaskStatus::Blocked)->count(),
                ];
            })->sortByDesc('committed')->values();
    }

    /** Limits a task query to one assignee; no filter when the id is null. */
    private function assignedTo(Builder|Relation $query, ?int $assigneeId): Builder|Relation
    {
        if ($assigneeId !== null) {
            $query->whereHas('assignees', fn (Builder $a) => $a->where('users.id', $assigneeId));
        }

        return $query;
    }
}
