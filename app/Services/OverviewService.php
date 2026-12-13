<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Percent;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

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

    public function __construct(private readonly SprintService $sprints) {}

    /**
     * @return array{
     *     stats: array<string, array{value:int, delta:?string}>,
     *     workload: Collection<int, User>,
     *     sprint: ?array{model: Sprint, overview: array<string, mixed>},
     *     attention: array<string, array{items: Collection<int, array<string, mixed>>, total: int}>,
     *     attention_tab: string
     * }
     */
    public function summary(User $user, ?UserRole $roleScope = null): array
    {
        $weekAgo = now()->subDays(7);
        $attention = $this->attention($user);

        return [
            'stats' => [
                'open_tickets' => $this->stat(Ticket::query()->visibleTo($user)->open()->count(), $this->openTicketsAt($weekAgo, $user)),
                'open_tasks' => $this->stat(Task::query()->visibleTo($user)->unfinished()->count(), $this->openTasksAt($weekAgo, $user)),
                'overdue' => $this->stat(
                    Ticket::query()->visibleTo($user)->overdue()->count() + Task::query()->visibleTo($user)->overdue()->count(),
                    $this->overdueAt($weekAgo, $user),
                ),
            ],
            'workload' => $this->workload($roleScope, $user),
            'sprint' => $this->currentSprint($user),
            'attention' => $attention,
            'attention_tab' => self::defaultAttentionTab($attention),
        ];
    }

    /** @return array{value:int, delta:?string} */
    private function stat(int $current, int $previous): array
    {
        return ['value' => $current, 'delta' => Percent::change($current, $previous, 0)];
    }

    /** Tickets that were open at $moment: created before it and not yet resolved by then. */
    private function openTicketsAt(CarbonInterface $moment, User $viewer): int
    {
        return Ticket::query()->visibleTo($viewer)->where('created_at', '<=', $moment)->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>', $moment))->count();
    }

    private function openTasksAt(CarbonInterface $moment, User $viewer): int
    {
        return Task::query()->visibleTo($viewer)->where('created_at', '<=', $moment)->where(fn ($q) => $q->whereNull('completed_at')->orWhere('completed_at', '>', $moment))->count();
    }

    private function overdueAt(CarbonInterface $moment, User $viewer): int
    {
        $tickets = Ticket::query()->visibleTo($viewer)->where('created_at', '<=', $moment)->whereNotNull('due_date')->where('due_date', '<', $moment)
            ->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>', $moment))->count();

        $tasks = Task::query()->visibleTo($viewer)->where('created_at', '<=', $moment)->whereNotNull('due_date')->where('due_date', '<', $moment->toDateString())
            ->where(fn ($q) => $q->whereNull('completed_at')->orWhere('completed_at', '>', $moment))->count();

        return $tickets + $tasks;
    }

    /** @return Collection<int, User> */
    private function workload(?UserRole $scope, User $viewer): Collection
    {
        return User::query()->active()
            ->when($scope, fn ($q, UserRole $r) => $q->where('role', $r->value))
            ->whereIn('role', [UserRole::Admin->value, UserRole::ProjectManager->value, UserRole::TeamMember->value])
            ->withCount([
                'assignedTickets as tickets_count' => fn ($q) => $q->visibleTo($viewer)->open(),
                'assignedTasks as tasks_count' => fn ($q) => $q->visibleTo($viewer)->unfinished(),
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
    private function attention(User $viewer): array
    {
        $ticketLimit = now()->startOfDay()->addDays(TicketInsightService::SOON_DAYS + 1);

        $tickets = Ticket::query()->visibleTo($viewer)->open()
            ->where(fn ($q) => $q->where('due_date', '<', $ticketLimit)->orWhere('priority', Priority::Critical->value));

        $tasks = Task::query()->visibleTo($viewer)->unfinished()
            ->where('status', '!=', TaskStatus::Blocked->value)
            ->whereDate('due_date', '<=', now()->addDays(TaskInsightService::SOON_DAYS)->toDateString());

        $blocked = Task::query()->visibleTo($viewer)->unfinished()->where('status', TaskStatus::Blocked->value);

        return [
            self::TAB_TICKETS => $this->attentionGroup($tickets),
            self::TAB_TASKS => $this->attentionGroup($tasks),
            self::TAB_BLOCKED => $this->attentionGroup($blocked),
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
    private function attentionGroup(Builder $query): array
    {
        return [
            'items' => (clone $query)->with(['assignees', 'team'])
                ->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('id')
                ->limit(self::ATTENTION_LIMIT)->get()
                ->map(fn ($item): array => $this->attentionRow($item))->values(),
            'total' => (clone $query)->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function attentionRow(Ticket|Task $item): array
    {
        return [
            'type' => $item instanceof Ticket ? 'ticket' : 'task',
            'model' => $item,
            'reference' => $item->reference,
            'title' => $item->title,
            'assignees' => $item->assignees,
            'team' => $item->team->name,
            'status' => $item->status,
            'priority' => $item->priority,
            'due' => $item->due_date,
            'age_days' => (int) $item->created_at->diffInDays(now()),
            'blocked_reason' => $item instanceof Task ? $item->blocked_reason : null,
        ];
    }
}
