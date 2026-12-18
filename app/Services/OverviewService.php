<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\Activity\Timeline;
use App\Services\Activity\TimelineEntry;
use App\Services\Operations\Work\SprintService;
use App\Services\Operations\Work\TaskInsightService;
use App\Services\Reports\Percent;
use App\Services\Tech\Tickets\TicketInsightService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/** Read-model for the dashboard. */
class OverviewService
{
    public const TAB_TICKETS = 'tickets';

    public const TAB_TASKS = 'tasks';

    public const TAB_BLOCKED = 'blocked';

    /** @var list<string> Order of the tabs in the Needs attention card. */
    public const ATTENTION_TABS = [self::TAB_TICKETS, self::TAB_TASKS, self::TAB_BLOCKED];

    /** Rows shown per tab; the tab badge always shows the real total. */
    public const ATTENTION_LIMIT = 6;

    /** Days ahead covered by the "due soon" counter and the deadlines list of the dashboard. */
    public const DEADLINE_DAYS = 7;

    /** Rows of "my assigned tickets" and "my assigned tasks". */
    public const MINE_LIMIT = 5;

    /** Rows of the deadlines list. */
    public const DEADLINE_LIMIT = 8;

    /** Rows of the recent activity list. */
    public const ACTIVITY_LIMIT = 8;

    /** Ticket statuses that never count as work, now or in the comparison with a week ago (same rule as Ticket::open). */
    private const NOT_COUNTED_TICKET_STATUSES = ['draft', 'archived'];

    public function __construct(private readonly SprintService $sprints, private readonly Timeline $timeline) {}

    /**
     * @return array{
     *     stats: array<string, array{value:int, delta:?string}>,
     *     workload: Collection<int, User>,
     *     sprint: ?array{model: Sprint, overview: array<string, mixed>},
     *     attention: array<string, array{items: Collection<int, array<string, mixed>>, total: int}>,
     *     attention_tab: string
     * }
     */
    public function summary(User $user): array
    {
        $weekAgo = now()->subDays(7);
        $internal = Gate::forUser($user)->allows('viewAny', Task::class);
        $attention = $this->attention($user, $internal);

        return [
            'stats' => [
                'open_tickets' => $this->stat(Ticket::query()->visibleTo($user)->open()->count(), $this->openTicketsAt($weekAgo, $user)),
                'open_tasks' => $this->stat($this->committedTasks($user)->count(), $this->openTasksAt($weekAgo, $user)),
                'overdue' => $this->stat(
                    Ticket::query()->visibleTo($user)->overdue()->count() + $this->committedTasks($user)->overdue()->count(),
                    $this->overdueAt($weekAgo, $user),
                ),
            ],
            'internal' => $internal,
            'workload' => $internal ? $this->workload($user) : collect(),
            'sprint' => $this->currentSprint($user),
            'attention' => $attention,
            'attention_tab' => self::defaultAttentionTab($attention),
        ];
    }

    /**
     * The "my work" block of the dashboard. Everything is limited to what is assigned to $user AND inside what
     * the user may see: Ticket::visibleTo and Task::visibleTo in the query, then the policies for every row that is
     * shown. A viewer who has no internal work pages (TaskPolicy::viewAny, e.g. a client) gets the empty shape.
     *
     * @return array{
     *     internal: bool,
     *     window_days: int,
     *     counters: array{open_tickets: int, open_tasks: int, overdue: int, due_soon: int},
     *     tickets: Collection<int, Ticket>,
     *     tasks: Collection<int, Task>,
     *     deadlines: Collection<int, array{type: string, model: Ticket|Task, reference: string, title: string, due: CarbonInterface}>,
     *     activity: Collection<int, TimelineEntry>
     * }
     */
    public function personal(User $user): array
    {
        if (! Gate::forUser($user)->allows('viewAny', Task::class)) {
            return [
                'internal' => false,
                'window_days' => self::DEADLINE_DAYS,
                'counters' => ['open_tickets' => 0, 'open_tasks' => 0, 'overdue' => 0, 'due_soon' => 0],
                'tickets' => collect(),
                'tasks' => collect(),
                'deadlines' => collect(),
                'activity' => collect(),
            ];
        }

        $tickets = $this->assignedTickets($user);
        $tasks = $this->assignedTasks($user);

        return [
            'internal' => true,
            'window_days' => self::DEADLINE_DAYS,
            'counters' => [
                'open_tickets' => (clone $tickets)->count(),
                'open_tasks' => (clone $tasks)->count(),
                'overdue' => (clone $tickets)->overdue()->count() + (clone $tasks)->overdue()->count(),
                'due_soon' => $this->dueSoonTickets(clone $tickets)->count() + $this->dueSoonTasks(clone $tasks)->count(),
            ],
            'tickets' => $this->permitted($user, 'viewInternal', $this->nearestFirst(clone $tickets, self::MINE_LIMIT)),
            'tasks' => $this->permitted($user, 'view', $this->nearestFirst(clone $tasks, self::MINE_LIMIT)),
            'deadlines' => $this->deadlines($user),
            'activity' => $this->recentActivity($user),
        ];
    }

    /** @return Builder<Ticket> */
    private function assignedTickets(User $user): Builder
    {
        return Ticket::query()->visibleTo($user)->open()
            ->whereHas('assignees', fn (Builder $a) => $a->where('users.id', $user->getKey()));
    }

    /** @return Builder<Task> */
    private function assignedTasks(User $user): Builder
    {
        return $this->committedTasks($user)
            ->whereHas('assignees', fn (Builder $a) => $a->where('users.id', $user->getKey()));
    }

    /**
     * Open tasks the viewer may see that are real commitments. A draft is not work yet (TaskInsightService and
     * Reports\EmployeeWork leave it out too), so no dashboard counter, list or comparison includes it.
     *
     * @return Builder<Task>
     */
    private function committedTasks(User $viewer): Builder
    {
        return Task::query()->visibleTo($viewer)->unfinished()->where('tasks.status', '!=', TaskStatus::Draft->value);
    }

    /**
     * Not overdue yet and due before the end of the day that is DEADLINE_DAYS from today. A ticket due at midnight
     * is a date-only deadline: it is still on time all day, the same rule as Ticket::scopeOverdue.
     *
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    private function dueSoonTickets(Builder $query): Builder
    {
        $dateOnly = "time(due_date) = '00:00:00'";
        $end = now()->startOfDay()->addDays(self::DEADLINE_DAYS + 1);

        return $query->whereNotNull('due_date')
            ->whereRaw("(({$dateOnly} and due_date >= ? and due_date < ?) or (not ({$dateOnly}) and due_date >= ? and due_date < ?))", [now()->startOfDay(), $end, now(), $end]);
    }

    /**
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    private function dueSoonTasks(Builder $query): Builder
    {
        return $query->whereNotNull('due_date')
            ->whereDate('due_date', '>=', now()->toDateString())
            ->whereDate('due_date', '<=', now()->addDays(self::DEADLINE_DAYS)->toDateString());
    }

    /**
     * @template TModel of Ticket|Task
     *
     * @param  Builder<TModel>  $query
     * @return Collection<int, TModel>
     */
    private function nearestFirst(Builder $query, int $limit): Collection
    {
        return $query->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('id')->limit($limit)->get();
    }

    /**
     * Keeps the rows the policy lets the viewer open (a draft that belongs to somebody else, for instance, is dropped).
     *
     * @template TModel of Ticket|Task
     *
     * @param  Collection<int, TModel>  $items
     * @return Collection<int, TModel>
     */
    private function permitted(User $user, string $ability, Collection $items): Collection
    {
        return $items->filter(fn (Ticket|Task $item): bool => Gate::forUser($user)->allows($ability, $item))->values();
    }

    /** @return Collection<int, array{type: string, model: Ticket|Task, reference: string, title: string, due: CarbonInterface}> */
    private function deadlines(User $user): Collection
    {
        $row = fn (Ticket|Task $item, string $type): array => [
            'type' => $type,
            'model' => $item,
            'reference' => $item->reference,
            'title' => $item->title,
            'due' => $item->due_date,
        ];

        $tickets = $this->dueSoonTickets($this->assignedTickets($user))->orderBy('due_date')->orderBy('id')->limit(self::DEADLINE_LIMIT)->get();
        $tasks = $this->dueSoonTasks($this->assignedTasks($user))->orderBy('due_date')->orderBy('id')->limit(self::DEADLINE_LIMIT)->get();

        return $this->permitted($user, 'viewInternal', $tickets)->map(fn (Ticket $t): array => $row($t, 'ticket'))
            ->concat($this->permitted($user, 'view', $tasks)->map(fn (Task $t): array => $row($t, 'task')))
            ->sortBy(fn (array $r): int => $r['due']->getTimestamp())
            ->take(self::DEADLINE_LIMIT)
            ->values();
    }

    /**
     * Newest activity on the tickets and tasks the viewer may see. The four activity tables are per subject now
     *, so the feed asks the two that carry work items and applies the same policies row by row:
     * TicketPolicy::viewInternal keeps a draft away from everybody but its owner and the managers.
     *
     * @return Collection<int, TimelineEntry>
     */
    private function recentActivity(User $user): Collection
    {
        $limit = self::ACTIVITY_LIMIT * 4;

        $ticketRows = TicketActivity::query()
            ->whereIn('ticket_id', Ticket::query()->visibleTo($user)->select('tickets.id'))
            ->with('actor')->latest('created_at')->latest('id')->limit($limit)->get();

        $taskRows = TaskActivity::query()
            ->whereIn('task_id', Task::query()->visibleTo($user)->select('tasks.id'))
            ->with('actor')->latest('created_at')->latest('id')->limit($limit)->get();

        $tickets = Ticket::query()->whereKey($ticketRows->pluck('ticket_id')->unique()->all())->get()->keyBy(fn (Ticket $t): int => (int) $t->getKey());
        $tasks = Task::query()->whereKey($taskRows->pluck('task_id')->unique()->all())->get()->keyBy(fn (Task $t): int => (int) $t->getKey());

        $visibleTickets = $ticketRows->filter(function (TicketActivity $row) use ($tickets, $user): bool {
            $ticket = $tickets[$row->ticket_id] ?? null;

            return $ticket instanceof Ticket && Gate::forUser($user)->allows('viewInternal', $ticket);
        });

        $visibleTasks = $taskRows->filter(function (TaskActivity $row) use ($tasks, $user): bool {
            $task = $tasks[$row->task_id] ?? null;

            return $task instanceof Task && Gate::forUser($user)->allows('view', $task);
        });

        return $visibleTickets->concat($visibleTasks)
            ->sortByDesc(fn ($row): int => $row->created_at->getTimestamp())
            ->take(self::ACTIVITY_LIMIT)
            ->map(fn ($row): TimelineEntry => $this->timeline->entry($row))
            ->values();
    }

    /** @return array{value:int, delta:?string} */
    private function stat(int $current, int $previous): array
    {
        return ['value' => $current, 'delta' => Percent::change($current, $previous, 0)];
    }

    /** Tickets that were open at $moment: created before it and not yet resolved by then. */
    private function openTicketsAt(CarbonInterface $moment, User $viewer): int
    {
        return Ticket::query()->visibleTo($viewer)->whereNotIn('tickets.status', self::NOT_COUNTED_TICKET_STATUSES)->where('created_at', '<=', $moment)->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>', $moment))->count();
    }

    private function openTasksAt(CarbonInterface $moment, User $viewer): int
    {
        return Task::query()->visibleTo($viewer)->openAt($moment)->where('tasks.status', '!=', TaskStatus::Draft->value)->count();
    }

    private function overdueAt(CarbonInterface $moment, User $viewer): int
    {
        $tickets = Ticket::query()->visibleTo($viewer)->whereNotIn('tickets.status', self::NOT_COUNTED_TICKET_STATUSES)->where('created_at', '<=', $moment)->whereNotNull('due_date')->where('due_date', '<', $moment)
            ->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>', $moment))->count();

        $tasks = Task::query()->visibleTo($viewer)->openAt($moment)->where('tasks.status', '!=', TaskStatus::Draft->value)->whereNotNull('due_date')->where('due_date', '<', $moment->toDateString())
            ->count();

        return $tickets + $tasks;
    }

    /**
     * One dashboard per role (phase 7): the owner sees every team's people, a manager the people of their own team,
     * and a member their own work and nobody else's. The role is read from the signed-in user and never from a
     * request parameter, so nobody can ask for somebody else's view.
     *
     * @return Collection<int, User>
     */
    private function workload(User $viewer): Collection
    {
        return User::query()->active()
            ->when($viewer->role === UserRole::Owner, fn ($q) => $q)
            ->when($viewer->role->canManageProjects() && $viewer->role !== UserRole::Owner, fn ($q) => $q
                ->where(fn ($team) => $team
                    ->where('users.id', $viewer->getKey())
                    ->when($viewer->team_id !== null, fn ($t) => $t->orWhere('users.team_id', $viewer->team_id))))
            ->when(! $viewer->role->canManageProjects(), fn ($q) => $q->where('users.id', $viewer->getKey()))
            ->whereIn('role', UserRole::values())
            ->withCount([
                'assignedTickets as tickets_count' => fn ($q) => $q->visibleTo($viewer)->open(),
                'assignedTasks as tasks_count' => fn ($q) => $q->visibleTo($viewer)->unfinished()->where('tasks.status', '!=', TaskStatus::Draft->value),
                'followedTickets as followed_count' => fn ($q) => $q->visibleTo($viewer)->open(),
            ])
            ->with('team')
            ->get()
            ->sortByDesc(fn (User $u): int => $u->tickets_count + $u->tasks_count)
            ->take(4)
            ->values();
    }

    /** @return array{model: Sprint, overview: array<string, mixed>}|null */
    private function currentSprint(User $user): ?array
    {
        $sprint = Sprint::query()->visibleTo($user)->active()->with('team')
            ->orderByRaw('case when team_id = ? then 0 else 1 end', [$user->team_id ?? 0])
            ->orderBy('start_date')->first();

        return $sprint ? ['model' => $sprint, 'overview' => $this->sprints->overview($sprint, $user)] : null;
    }

    /**
     * "Needs attention", one list per tab (each capped at ATTENTION_LIMIT rows, with its real total):
     *  - tickets: open tickets that are overdue, due soon or critical;
     *  - tasks:   unfinished, NOT blocked tasks that are overdue or due soon;
     *    "soon" is the same window as the health cards (SOON_DAYS days after today);
     *  - blocked: unfinished blocked tasks, whatever their due date.
     * A blocked task therefore shows up in the "blocked" tab only, never twice.
     *
     * @return array{
     *     tickets: array{items: Collection<int, array<string, mixed>>, total: int},
     *     tasks: array{items: Collection<int, array<string, mixed>>, total: int},
     *     blocked: array{items: Collection<int, array<string, mixed>>, total: int}
     * }
     */
    private function attention(User $viewer, bool $internal): array
    {
        $ticketLimit = now()->startOfDay()->addDays(TicketInsightService::SOON_DAYS + 1);

        $tickets = Ticket::query()->visibleTo($viewer)->open()
            ->where(fn ($q) => $q->where('due_date', '<', $ticketLimit)->orWhere('priority', Priority::Critical->value));

        $tasks = $this->committedTasks($viewer)
            ->where('status', '!=', TaskStatus::Blocked->value)
            ->whereDate('due_date', '<=', now()->addDays(TaskInsightService::SOON_DAYS)->toDateString());

        $blocked = $this->committedTasks($viewer)->where('status', TaskStatus::Blocked->value);

        return [
            self::TAB_TICKETS => $this->attentionGroup($tickets, $internal, $viewer),
            self::TAB_TASKS => $this->attentionGroup($tasks, $internal, $viewer),
            self::TAB_BLOCKED => $this->attentionGroup($blocked, $internal, $viewer),
        ];
    }

    /**
     * The tab that is open first: the first one that has something in it, "tickets" when all are empty.
     *
     * @param  array<string, array{total: int}>  $attention
     */
    public static function defaultAttentionTab(array $attention): string
    {
        foreach (self::ATTENTION_TABS as $tab) {
            if (($attention[$tab]['total'] ?? 0) > 0) {
                return $tab;
            }
        }

        return self::TAB_TICKETS;
    }

    /** @return array{items: Collection<int, array<string, mixed>>, total: int} */
    private function attentionGroup(Builder $query, bool $internal, User $viewer): array
    {
        $items = (clone $query)->with($internal ? ['assignees', 'team'] : [])
            ->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('id')
            ->limit(self::ATTENTION_LIMIT)->get();

        if ($internal) {
            $items = $items->filter(fn (Ticket|Task $item): bool => Gate::forUser($viewer)->allows($item instanceof Ticket ? 'viewInternal' : 'view', $item))->values();
        }

        return [
            'items' => $items->map(fn ($item): array => $this->attentionRow($item, $internal))->values(),
            'total' => (clone $query)->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function attentionRow(Ticket|Task $item, bool $internal): array
    {
        return [
            'type' => $item instanceof Ticket ? 'ticket' : 'task',
            'model' => $item,
            'reference' => $item->reference,
            'title' => $item->title,
            'assignees' => $internal ? $item->assignees : collect(),
            'team' => $internal ? $item->team->name : null,
            'status' => $item->status,
            'priority' => $item->priority,
            'due' => $item->due_date,
            'age_days' => (int) $item->created_at->diffInDays(now()),
            'blocked_reason' => $item instanceof Task ? $item->blocked_reason : null,
        ];
    }
}
