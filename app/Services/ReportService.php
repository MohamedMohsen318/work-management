<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Enums\WorkflowOwner;
use App\Models\ActivityLog;
use App\Models\ChecklistItem;
use App\Models\Comment;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Percent;
use App\Support\ReportFilters;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * Performance reports. All figures are derived from the operational tables (no separate reporting store).
 * Aggregation is done with the query builder where cheap and with collections where the logic needs history;
 * for very large datasets move the heavy parts into scheduled snapshots.
 */
class ReportService
{
    public function __construct(private readonly TicketTimeService $times) {}

    /** @return array<string, mixed> */
    public function tickets(ReportFilters $f): array
    {
        $prev = $f->previous();

        $created = $this->ticketsCreated($f)->count();
        $createdPrev = $this->ticketsCreated($prev)->count();
        $resolved = $this->ticketsResolved($f)->count();
        $resolvedPrev = $this->ticketsResolved($prev)->count();
        $rate = Percent::of($resolved, $created);
        $ratePrev = Percent::of($resolvedPrev, $createdPrev);
        $pending = $this->base($f)->open()->count();
        $pendingPrev = $this->base($f)->where('created_at', '<', $f->from)->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>=', $f->from))->count();

        $hours = $this->hoursByOwner($f);
        $hoursPrev = $this->hoursByOwner($prev);

        $open = $this->base($f)->open()->get(['id', 'created_at']);

        return [
            'kpis' => [
                'created' => ['value' => $created, 'delta' => Percent::change($created, $createdPrev)],
                'resolved' => ['value' => $resolved, 'delta' => Percent::change($resolved, $resolvedPrev)],
                'resolution_rate' => ['value' => $rate, 'delta' => $this->points($rate, $ratePrev)],
                'mention_response' => $this->delta($this->mentionResponseMinutes($f), $this->mentionResponseMinutes($prev)),
                'responsible_action' => $this->delta($this->firstActionMinutes($f), $this->firstActionMinutes($prev)),
                'pending' => ['value' => $pending, 'delta' => Percent::change($pending, $pendingPrev)],
            ],
            'time_kpis' => [
                'tech' => ['value' => $hours['tech'], 'delta' => Percent::change($hours['tech'], $hoursPrev['tech'])],
                'operations' => ['value' => $hours['operations'], 'delta' => Percent::change($hours['operations'], $hoursPrev['operations'])],
                'customer' => ['value' => $hours['customer'], 'delta' => Percent::change($hours['customer'], $hoursPrev['customer'])],
            ],
            'created_vs_resolved' => $this->createdVsResolved($f),
            'status_distribution' => $this->ticketStatusDistribution($f),
            'time_by_owner' => $hours,
            'aging' => $this->aging($open),
            'attention' => $this->attentionTickets($f),
        ];
    }

    /** @return array<string, mixed> */
    public function tasks(ReportFilters $f): array
    {
        $prev = $f->previous();

        $created = $this->tasksCreated($f)->count();
        $createdPrev = $this->tasksCreated($prev)->count();
        $completed = $this->tasksCompleted($f)->count();
        $completedPrev = $this->tasksCompleted($prev)->count();
        $rate = Percent::of($completed, $created);
        $ratePrev = Percent::of($completedPrev, $createdPrev);
        $blocked = $this->taskBase($f)->where('status', TaskStatus::Blocked->value)->count();
        $overdue = $this->taskBase($f)->overdue()->count();
        $cycle = $this->avgCycleDays($f);
        $cyclePrev = $this->avgCycleDays($prev);

        $periodTasks = $this->tasksCreated($f)->with('checklistItems')->get();
        $items = $periodTasks->flatMap->checklistItems;
        $itemsDone = $items->where('is_done', true)->count();

        return [
            'kpis' => [
                'created' => ['value' => $created, 'delta' => Percent::change($created, $createdPrev)],
                'completed' => ['value' => $completed, 'delta' => Percent::change($completed, $completedPrev)],
                'completion_rate' => ['value' => $rate, 'delta' => $this->points($rate, $ratePrev)],
                'blocked' => ['value' => $blocked, 'delta' => Percent::change($blocked, $this->taskBase($prev)->where('status', TaskStatus::Blocked->value)->count())],
                'overdue' => ['value' => $overdue, 'delta' => null],
                'cycle_time' => ['value' => $cycle, 'delta' => $cyclePrev > 0 ? ($cycle - $cyclePrev >= 0 ? '+' : '-').number_format(abs($cycle - $cyclePrev), 1) : null],
            ],
            'status_distribution' => $this->taskStatusDistribution($periodTasks),
            'work_by_priority' => $this->tasksByPriority($periodTasks),
            'checklist' => ['completed' => $itemsDone, 'remaining' => $items->count() - $itemsDone, 'total' => $items->count(), 'percent' => Percent::of($itemsDone, $items->count())],
            'backlog_vs_sprint' => $this->backlogVsSprint($f),
            'completion_trend' => $this->completionTrend($f),
            'attention' => $this->attentionTasks($f),
        ];
    }

    /** @return array<string, mixed> */
    public function sprints(ReportFilters $f): array
    {
        $sprint = $this->selectedSprint($f);

        if ($sprint === null) {
            return ['sprint' => null];
        }

        $compare = $f->compareSprintId
            ? Sprint::query()->find($f->compareSprintId)
            : Sprint::query()->where('team_id', $sprint->team_id)->where('start_date', '<', $sprint->start_date)->orderByDesc('start_date')->first();

        $metrics = $this->sprintMetrics($sprint, $f->assigneeId);
        $before = $compare ? $this->sprintMetrics($compare, $f->assigneeId) : null;
        $diff = fn (string $key): ?string => $before ? Percent::change($metrics[$key], $before[$key]) : null;

        return [
            'sprint' => $sprint->load('team'),
            'compare' => $compare,
            'kpis' => [
                'committed' => ['value' => $metrics['committed'], 'delta' => $diff('committed'), 'previous' => $before['committed'] ?? null],
                'completed' => ['value' => $metrics['completed'], 'delta' => $diff('completed'), 'previous' => $before['completed'] ?? null],
                'completion_rate' => ['value' => $metrics['rate'], 'delta' => $before ? $this->points($metrics['rate'], $before['rate']) : null, 'previous' => $before['rate'] ?? null],
                'carried' => ['value' => $metrics['carried'], 'delta' => $diff('carried'), 'previous' => $before['carried'] ?? null],
                'blocked' => ['value' => $metrics['blocked'], 'delta' => $diff('blocked'), 'previous' => $before['blocked'] ?? null],
                'checklist' => ['value' => $metrics['checklist'], 'delta' => $before ? $this->points($metrics['checklist'], $before['checklist']) : null, 'previous' => $before['checklist'] ?? null],
            ],
            'velocity' => $this->velocity($sprint, $f->assigneeId),
            'burndown' => $this->burndown($sprint, $metrics['committed'], $f->assigneeId),
            'current' => ['done' => $metrics['completed'], 'total' => $metrics['committed'], 'percent' => $metrics['rate']],
            'forecast' => $this->forecast($sprint, $metrics),
            'delivery' => $this->teamDelivery($sprint, $f->assigneeId),
            'carry_over' => $this->assignedTo(Task::query(), $f->assigneeId)->where('carried_over_from_sprint_id', $sprint->id)->with(['assignees', 'sprint'])->orderBy('id')->get(),
        ];
    }

    // ------------------------------------------------------------------ tickets

    /** @return Builder<Ticket> */
    private function base(ReportFilters $f): Builder
    {
        // A draft is not work that has been created yet.
        return Ticket::query()
            ->where('status', '!=', TicketStatus::Draft->value)
            ->when($f->teamId !== null, fn (Builder $q) => $q->where('team_id', $f->teamId))
            ->when($f->categoryId, fn (Builder $q, int $v) => $q->where('category_id', $v))
            ->when($f->priority, fn (Builder $q, string $v) => $q->where('priority', $v))
            ->when($f->assigneeId, fn (Builder $q, int $v) => $q->whereHas('assignees', fn (Builder $a) => $a->where('users.id', $v)));
    }

    /**
     * The tickets created in the period. Also the single source of the CSV, PDF and Excel exports, so a file always
     * holds exactly the rows the report counts as "created".
     *
     * @return Builder<Ticket>
     */
    public function ticketsCreated(ReportFilters $f): Builder
    {
        return $this->base($f)->whereBetween('created_at', [$f->from, $f->to]);
    }

    /** @return Builder<Ticket> */
    private function ticketsResolved(ReportFilters $f): Builder
    {
        return $this->base($f)->whereBetween('resolved_at', [$f->from, $f->to]);
    }

    /** @return array{tech: float, operations: float, customer: float} average hours per resolved ticket */
    private function hoursByOwner(ReportFilters $f): array
    {
        $tickets = $this->ticketsResolved($f)->with('statusHistories')->orderByDesc('id')->limit(1000)->get();
        $sum = [WorkflowOwner::Tech->value => 0, WorkflowOwner::Operations->value => 0, WorkflowOwner::Customer->value => 0];

        foreach ($tickets as $ticket) {
            foreach ($this->times->breakdown($ticket) as $owner => $seconds) {
                $sum[$owner] += $seconds;
            }
        }

        $n = max(1, $tickets->count());

        return [
            'tech' => round($sum['tech'] / $n / 3600, 1),
            'operations' => round($sum['operations'] / $n / 3600, 1),
            'customer' => round($sum['customer'] / $n / 3600, 1),
        ];
    }

    /** Average minutes between a ticket being created and its first status change. */
    private function firstActionMinutes(ReportFilters $f): int
    {
        $tickets = $this->ticketsCreated($f)->with('statusHistories')->orderByDesc('id')->limit(1000)->get();

        $minutes = $tickets->map(function (Ticket $t): ?float {
            $first = $t->statusHistories->skip(1)->first();

            return $first ? $t->created_at->diffInMinutes($first->created_at, false) : null;
        })->filter(fn (?float $m): bool => $m !== null && $m >= 0);

        return (int) round($minutes->avg() ?? 0);
    }

    /** Average minutes between an @mention and the mentioned user's next comment on the same item. */
    private function mentionResponseMinutes(ReportFilters $f): int
    {
        $mentions = ActivityLog::query()->where('event', 'comment_added')->whereBetween('created_at', [$f->from, $f->to])
            // A team report only measures mentions on that team's tickets and tasks.
            ->when($f->teamId !== null, fn (Builder $q) => $q->where(fn (Builder $any) => $any
                ->where(fn (Builder $t) => $t->where('subject_type', 'ticket')->whereIn('subject_id', Ticket::query()->where('team_id', $f->teamId)->select('id')))
                ->orWhere(fn (Builder $t) => $t->where('subject_type', 'task')->whereIn('subject_id', Task::query()->where('team_id', $f->teamId)->select('id')))))
            ->orderByDesc('id')->limit(500)->get()
            ->filter(fn (ActivityLog $l): bool => ! empty($l->properties['mentions'] ?? []));

        if ($mentions->isEmpty()) {
            return 0;
        }

        $comments = Comment::query()->whereIn('commentable_id', $mentions->pluck('subject_id'))->orderBy('created_at')->get()->groupBy(fn (Comment $c): string => $c->commentable_type.':'.$c->commentable_id);

        $durations = [];
        foreach ($mentions as $log) {
            foreach ($log->properties['mentions'] as $userId) {
                $reply = ($comments[$log->subject_type.':'.$log->subject_id] ?? collect())->first(fn (Comment $c): bool => $c->user_id === $userId && $c->created_at->greaterThan($log->created_at));
                if ($reply) {
                    $durations[] = $log->created_at->diffInMinutes($reply->created_at);
                }
            }
        }

        return $durations === [] ? 0 : (int) round(array_sum($durations) / count($durations));
    }

    /** @return array{labels: list<string>, created: list<int>, resolved: list<int>} */
    private function createdVsResolved(ReportFilters $f): array
    {
        $created = $this->ticketsCreated($f)->get(['created_at'])->countBy(fn (Ticket $t): string => $t->created_at->format('Y-m-d'));
        $resolved = $this->ticketsResolved($f)->get(['resolved_at'])->countBy(fn (Ticket $t): string => $t->resolved_at->format('Y-m-d'));

        $labels = $c = $r = [];
        for ($day = $f->from; $day->lessThanOrEqualTo($f->to); $day = $day->addDay()) {
            $key = $day->format('Y-m-d');
            $labels[] = $day->format('M j');
            $c[] = (int) ($created[$key] ?? 0);
            $r[] = (int) ($resolved[$key] ?? 0);
        }

        return ['labels' => $labels, 'created' => $c, 'resolved' => $r];
    }

    /** @return array{total: int, items: list<array{status: TicketStatus, value: int, percent: float}>} */
    private function ticketStatusDistribution(ReportFilters $f): array
    {
        $counts = $this->ticketsCreated($f)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $total = (int) $counts->sum();

        $items = collect(TicketStatus::cases())
            ->map(fn (TicketStatus $s): array => ['status' => $s, 'value' => (int) ($counts[$s->value] ?? 0), 'percent' => Percent::of((int) ($counts[$s->value] ?? 0), $total)])
            ->filter(fn (array $i): bool => $i['value'] > 0)->sortByDesc('value')->values()->all();

        return ['total' => $total, 'items' => $items];
    }

    /**
     * @param  Collection<int, Ticket>  $open
     * @return list<array{label: string, count: int, percent: float, danger: bool}>
     */
    private function aging(Collection $open): array
    {
        $buckets = [['0 – 1', 0, 1], ['2 – 3', 2, 3], ['4 – 7', 4, 7], ['8 – 14', 8, 14], ['> 14', 15, PHP_INT_MAX]];
        $total = $open->count();
        $ages = $open->map(fn (Ticket $t): int => (int) $t->created_at->diffInDays(now()));

        return array_map(function (array $b) use ($ages, $total): array {
            $count = $ages->filter(fn (int $d): bool => $d >= $b[1] && $d <= $b[2])->count();

            return ['label' => $b[0], 'count' => $count, 'percent' => Percent::of($count, $total), 'danger' => $b[2] === PHP_INT_MAX];
        }, $buckets);
    }

    /** @return Collection<int, Ticket> */
    private function attentionTickets(ReportFilters $f): Collection
    {
        return $this->base($f)->open()
            ->when($f->status, fn (Builder $q, string $v) => $q->where('status', $v))
            ->with(['assignees', 'team', 'category'])
            ->where(fn (Builder $q) => $q->where('due_date', '<', now())->orWhereIn('priority', ['critical', 'high'])->orWhere('updated_at', '<', now()->subDays(7)))
            ->orderBy('created_at')->limit(8)->get();
    }

    // -------------------------------------------------------------------- tasks

    /** @return Builder<Task> */
    private function taskBase(ReportFilters $f): Builder
    {
        return Task::query()
            ->when($f->teamId !== null, fn (Builder $q) => $q->where('team_id', $f->teamId))
            ->when($f->priority, fn (Builder $q, string $v) => $q->where('priority', $v))
            ->when($f->sprintId, fn (Builder $q, int $v) => $q->where('sprint_id', $v))
            ->when($f->assigneeId, fn (Builder $q, int $v) => $q->whereHas('assignees', fn (Builder $a) => $a->where('users.id', $v)));
    }

    /** @return Builder<Task> */
    private function tasksCreated(ReportFilters $f): Builder
    {
        return $this->taskBase($f)->whereBetween('created_at', [$f->from, $f->to]);
    }

    /** @return Builder<Task> */
    private function tasksCompleted(ReportFilters $f): Builder
    {
        return $this->taskBase($f)->whereBetween('completed_at', [$f->from, $f->to]);
    }

    private function avgCycleDays(ReportFilters $f): float
    {
        $days = $this->tasksCompleted($f)->get(['created_at', 'completed_at'])->map(fn (Task $t): float => $t->created_at->diffInHours($t->completed_at) / 24);

        return round((float) ($days->avg() ?? 0), 1);
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @return array{total: int, items: list<array{label: string, value: int, percent: float, key: string}>}
     */
    private function taskStatusDistribution(Collection $tasks): array
    {
        $total = $tasks->count();
        $overdue = $tasks->filter(fn (Task $t): bool => $t->isOverdue())->count();

        $items = collect(TaskStatus::cases())->map(function (TaskStatus $s) use ($tasks): array {
            $count = $tasks->where('status', $s)->count();
            // Overdue tasks form their own slice instead of staying in their "open" status.
            $count -= $s->isOpen() ? $tasks->where('status', $s)->filter(fn (Task $t): bool => $t->isOverdue())->count() : 0;

            return ['key' => $s->value, 'label' => $s->label(), 'value' => $count];
        })->push(['key' => 'overdue', 'label' => __('reports.overdue'), 'value' => $overdue]);

        return [
            'total' => $total,
            'items' => $items->filter(fn (array $i): bool => $i['value'] > 0)->map(fn (array $i): array => $i + ['percent' => Percent::of($i['value'], $total)])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @return list<array{priority: Priority, value: int}>
     */
    private function tasksByPriority(Collection $tasks): array
    {
        return collect(Priority::cases())->map(fn (Priority $p): array => ['priority' => $p, 'value' => $tasks->where('priority', $p)->count()])->all();
    }

    /** @return array{labels: list<string>, backlog: list<int>, sprint: list<int>} */
    private function backlogVsSprint(ReportFilters $f): array
    {
        $openAt = function (CarbonImmutable $moment) use ($f): Collection {
            return $this->taskBase(new ReportFilters($f->from, $f->to, $f->teamId, $f->assigneeId, null, $f->priority, null, null))
                ->where('created_at', '<=', $moment)->where(fn ($q) => $q->whereNull('completed_at')->orWhere('completed_at', '>', $moment))->get(['sprint_id']);
        };

        $start = $openAt($f->from);
        $end = $openAt($f->to);

        return [
            'labels' => [__('reports.start_of_period'), __('reports.end_of_period')],
            'backlog' => [$start->whereNull('sprint_id')->count(), $end->whereNull('sprint_id')->count()],
            'sprint' => [$start->whereNotNull('sprint_id')->count(), $end->whereNotNull('sprint_id')->count()],
        ];
    }

    /** @return array{labels: list<string>, values: list<float>} completion rate over time (completed / created so far) */
    private function completionTrend(ReportFilters $f): array
    {
        $step = max(1, (int) ceil($f->days() / 10));
        $tasks = $this->taskBase($f)->where('created_at', '<=', $f->to)->get(['created_at', 'completed_at']);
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
    private function attentionTasks(ReportFilters $f): Collection
    {
        return $this->taskBase($f)->unfinished()->with(['assignees', 'team'])
            ->where(fn (Builder $q) => $q->where('status', TaskStatus::Blocked->value)->orWhere('due_date', '<', now()->toDateString()))
            ->orderBy('due_date')->limit(8)->get();
    }

    // ------------------------------------------------------------------ sprints

    private function selectedSprint(ReportFilters $f): ?Sprint
    {
        if ($f->sprintId) {
            return Sprint::query()->find($f->sprintId);
        }

        return Sprint::query()->when($f->teamId !== null, fn ($q) => $q->where('team_id', $f->teamId))
            ->orderByRaw("case status when 'active' then 0 when 'completed' then 1 else 2 end")->orderByDesc('start_date')->first();
    }

    /** @return array{committed:int,completed:int,rate:float,carried:int,blocked:int,checklist:float} */
    private function sprintMetrics(Sprint $sprint, ?int $assigneeId = null): array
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

    /** @return array{labels: list<string>, completed: list<int>, committed: list<int>} */
    private function velocity(Sprint $sprint, ?int $assigneeId): array
    {
        $sprints = Sprint::query()->where('team_id', $sprint->team_id)->where('start_date', '<=', $sprint->start_date)->orderByDesc('start_date')->limit(6)->get()->reverse()->values();
        $metrics = $sprints->map(fn (Sprint $s): array => $this->sprintMetrics($s, $assigneeId));

        return ['labels' => $sprints->pluck('name')->all(), 'completed' => $metrics->pluck('completed')->all(), 'committed' => $metrics->pluck('committed')->all()];
    }

    /** @return array{labels: list<string>, actual: list<int>, ideal: list<float>} */
    private function burndown(Sprint $sprint, int $committed, ?int $assigneeId): array
    {
        $end = $sprint->status->isClosed() && $sprint->completed_at ? CarbonImmutable::instance($sprint->completed_at)->startOfDay() : CarbonImmutable::now()->startOfDay();
        $start = CarbonImmutable::instance($sprint->start_date)->startOfDay();
        $last = $end->greaterThan($sprint->end_date) ? CarbonImmutable::instance($sprint->end_date) : $end;
        $totalDays = max(1, (int) $start->diffInDays($sprint->end_date));
        $done = $this->assignedTo($sprint->tasks(), $assigneeId)->whereNotNull('completed_at')->get(['completed_at']);

        $labels = $actual = $ideal = [];
        for ($day = $start, $i = 0; $day->lessThanOrEqualTo($sprint->end_date); $day = $day->addDay(), $i++) {
            $labels[] = $day->format('M j');
            $ideal[] = round($committed * max(0, 1 - $i / $totalDays), 1);

            if ($day->lessThanOrEqualTo($last)) {
                $actual[] = $committed - $done->filter(fn (Task $t): bool => $t->completed_at->lessThanOrEqualTo($day->endOfDay()))->count();
            }
        }

        return ['labels' => $labels, 'actual' => $actual, 'ideal' => $ideal];
    }

    /**
     * @param  array{committed:int,completed:int,rate:float,carried:int,blocked:int,checklist:float}  $m
     * @return array{percent: float, done: int, total: int, on_track: bool}
     */
    private function forecast(Sprint $sprint, array $m): array
    {
        $duration = max(1, $sprint->durationInDays());
        $elapsed = $sprint->status->isClosed() ? $duration : max(1, min($duration, (int) $sprint->start_date->diffInDays(now()) + 1));
        $projected = $sprint->status->isClosed() ? $m['completed'] : min($m['committed'], (int) round($m['completed'] / $elapsed * $duration));

        return [
            'percent' => Percent::of($projected, $m['committed'], 0),
            'done' => $projected,
            'total' => $m['committed'],
            'on_track' => $m['committed'] === 0 || $projected >= $m['committed'] * 0.9,
        ];
    }

    /** @return Collection<int, array{user: User, committed:int, completed:int, rate: float, carried:int, blocked:int}> */
    private function teamDelivery(Sprint $sprint, ?int $assigneeId): Collection
    {
        $tasks = $this->assignedTo(Task::query(), $assigneeId)->where(fn ($q) => $q->where('sprint_id', $sprint->id)->orWhere('carried_over_from_sprint_id', $sprint->id))->with('assignees')->get();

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

    // ------------------------------------------------------------------ helpers

    /** Limits a task query to one assignee; no filter when the id is null. */
    private function assignedTo(Builder|Relation $query, ?int $assigneeId): Builder|Relation
    {
        if ($assigneeId !== null) {
            $query->whereHas('assignees', fn (Builder $a) => $a->where('users.id', $assigneeId));
        }

        return $query;
    }

    /** Percentage-point difference, e.g. "+2.3 pp". */
    private function points(float $current, float $previous): ?string
    {
        if ($previous == 0.0 && $current == 0.0) {
            return null;
        }

        $diff = round($current - $previous, 1);

        return ($diff >= 0 ? '+' : '-').number_format(abs($diff), 1).' pp';
    }

    /** @return array{value: int, delta: ?string} */
    private function delta(int $current, int $previous): array
    {
        return ['value' => $current, 'delta' => Percent::change($current, $previous)];
    }
}
