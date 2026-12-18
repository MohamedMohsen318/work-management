<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Services\Reports\Percent;
use App\Services\Reports\ReportFilters;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The task performance report. It returns raw keys and numbers only: status and period names are translated where
 * the report is drawn (the status key "overdue" is the extra slice for overdue tasks).
 */
final class TaskReport
{
    public function __construct(private readonly ReportClock $clock) {}

    /** @return array<string, mixed> */
    public function build(ReportFilters $f, ?User $viewer = null): array
    {
        $prev = $f->previous();

        $created = $this->created($f, $viewer)->count();
        $createdPrev = $this->created($prev, $viewer)->count();
        $completed = $this->completed($f, $viewer)->count();
        $completedPrev = $this->completed($prev, $viewer)->count();
        $rate = Percent::of($completed, $created);
        $ratePrev = Percent::of($completedPrev, $createdPrev);
        $blocked = $this->base($f, $viewer)->where('status', TaskStatus::Blocked->value)->count();
        $overdue = $this->base($f, $viewer)->overdue()->count();
        $cycle = $this->cycleDays($f, $viewer);
        $cyclePrev = $this->cycleDays($prev, $viewer);

        $periodTasks = $this->created($f, $viewer)->with('checklistItems')->get();
        $items = $periodTasks->flatMap->checklistItems;
        $itemsDone = $items->where('is_done', true)->count();

        return [
            'kpis' => [
                'created' => ['value' => $created, 'delta' => Percent::change($created, $createdPrev)],
                'completed' => ['value' => $completed, 'delta' => Percent::change($completed, $completedPrev)],
                'completion_rate' => ['value' => $rate, 'delta' => ReportMetrics::points($rate, $ratePrev)],
                'blocked' => ['value' => $blocked, 'delta' => Percent::change($blocked, $this->base($prev, $viewer)->where('status', TaskStatus::Blocked->value)->count())],
                'overdue' => ['value' => $overdue, 'delta' => null],
                'cycle_time' => ['value' => $cycle, 'delta' => ReportMetrics::dayDelta($cycle, $cyclePrev)],
            ],
            'status_distribution' => $this->statusDistribution($periodTasks),
            'work_by_priority' => $this->byPriority($periodTasks),
            'checklist' => ['completed' => $itemsDone, 'remaining' => $items->count() - $itemsDone, 'total' => $items->count(), 'percent' => Percent::of($itemsDone, $items->count())],
            'backlog_vs_sprint' => $this->backlogVsSprint($f, $viewer),
            'completion_trend' => $this->completionTrend($f, $viewer),
            'attention' => $this->attention($f, $viewer),
        ];
    }

    /**
     * The report's rows: the tasks the viewer may see (Task::visibleTo), then the filters. The scope is applied first,
     * so a team filter can never widen what the person is allowed to read.
     *
     * @return Builder<Task>
     */
    private function base(ReportFilters $f, ?User $viewer = null): Builder
    {
        $query = Task::query();

        if ($viewer !== null) {
            $query = $query->visibleTo($viewer);
        }

        return $query
            ->where('status', '!=', TaskStatus::Draft->value)
            ->when($f->teamId !== null, fn (Builder $q) => $q->where('team_id', $f->teamId))
            ->when($f->priority, fn (Builder $q, string $v) => $q->where('priority', $v))
            ->when($f->sprintId, fn (Builder $q, int $v) => $q->where('sprint_id', $v))
            ->when($f->assigneeId, fn (Builder $q, int $v) => $q->whereHas('assignees', fn (Builder $a) => $a->where('users.id', $v)));
    }

    /** @return Builder<Task> */
    private function created(ReportFilters $f, ?User $viewer = null): Builder
    {
        return $this->base($f, $viewer)->whereBetween('created_at', [$f->from, $f->to]);
    }

    /** @return Builder<Task> */
    private function completed(ReportFilters $f, ?User $viewer = null): Builder
    {
        return $this->base($f, $viewer)->whereBetween('completed_at', [$f->from, $f->to]);
    }

    private function cycleDays(ReportFilters $f, ?User $viewer = null): float
    {
        $days = $this->completed($f, $viewer)->get(['created_at', 'completed_at'])->map(fn (Task $t): float => $t->created_at->diffInHours($t->completed_at) / 24);

        return round((float) ($days->avg() ?? 0), 1);
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @return array{total: int, items: list<array{key: string, value: int, percent: float}>}
     */
    private function statusDistribution(Collection $tasks): array
    {
        $total = $tasks->count();
        $overdue = $tasks->filter(fn (Task $t): bool => $t->isOverdue())->count();

        $items = collect(TaskStatus::cases())->map(function (TaskStatus $s) use ($tasks): array {
            $count = $tasks->where('status', $s)->count();
            // Overdue tasks form their own slice instead of staying in their "open" status.
            $count -= $s->isOpen() ? $tasks->where('status', $s)->filter(fn (Task $t): bool => $t->isOverdue())->count() : 0;

            return ['key' => $s->value, 'value' => $count];
        })->push(['key' => 'overdue', 'value' => $overdue]);

        return [
            'total' => $total,
            'items' => $items->filter(fn (array $i): bool => $i['value'] > 0)->map(fn (array $i): array => $i + ['percent' => Percent::of($i['value'], $total)])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @return list<array{priority: Priority, value: int}>
     */
    private function byPriority(Collection $tasks): array
    {
        return collect(Priority::cases())->map(fn (Priority $p): array => ['priority' => $p, 'value' => $tasks->where('priority', $p)->count()])->all();
    }

    /** @return array{labels: list<string>, backlog: list<int>, sprint: list<int>} labels are the keys "start" and "end" */
    private function backlogVsSprint(ReportFilters $f, ?User $viewer = null): array
    {
        // Across every sprint: the sprint pick would otherwise empty the backlog side.
        $openAt = fn (CarbonImmutable $moment): Collection => $this->base($f->withoutSprint(), $viewer)->openAt($moment)->get(['sprint_id']);

        $start = $openAt($f->from);
        $end = $openAt($f->to);

        return [
            'labels' => ['start', 'end'],
            'backlog' => [$start->whereNull('sprint_id')->count(), $end->whereNull('sprint_id')->count()],
            'sprint' => [$start->whereNotNull('sprint_id')->count(), $end->whereNotNull('sprint_id')->count()],
        ];
    }

    /** @return array{labels: list<string>, values: list<float>} completion rate over time (completed / created so far) */
    private function completionTrend(ReportFilters $f, ?User $viewer = null): array
    {
        $step = max(1, (int) ceil($f->days() / 10));
        $tasks = $this->base($f, $viewer)->where('created_at', '<=', $f->to)->get(['created_at', 'completed_at']);
        $labels = $values = [];

        for ($day = $f->from; $day->lessThanOrEqualTo($f->to); $day = $day->addDays($step)) {
            $cutoff = $day->endOfDay();
            $created = $tasks->filter(fn (Task $t): bool => $t->created_at->lessThanOrEqualTo($cutoff));
            $done = $created->filter(fn (Task $t): bool => $t->completed_at !== null && $t->completed_at->lessThanOrEqualTo($cutoff));
            $labels[] = $day->format('M j');
            $values[] = Percent::of($done->count(), $created->count());
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /** @return Collection<int, Task> */
    private function attention(ReportFilters $f, ?User $viewer = null): Collection
    {
        return $this->base($f, $viewer)->unfinished()->with(['assignees', 'team'])
            ->where(fn (Builder $q) => $q->where('status', TaskStatus::Blocked->value)->orWhere('due_date', '<', $this->clock->now()->toDateString()))
            ->orderBy('due_date')->limit(8)->get();
    }
}
