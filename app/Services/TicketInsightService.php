<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numbers behind the tickets-area widgets: open-tickets card, health card and the workload table.
 * Same shape as TaskInsightService (the tasks area), so the two pages read as one system.
 *
 * Every threshold lives in a constant below (no config file, by decision) and the widgets print them, so the
 * screen never disagrees with the code. "Open" is Ticket::scopeOpen(): not resolved, not archived, not a draft.
 *
 * Deadline rule (the same everywhere in this class): a due_date that carries a time is compared as a moment; a
 * due_date that is only a date (stored as 00:00:00, which is what the create form sends) lasts until the END of
 * that day (23:59). So "due today" is never overdue before tomorrow.
 */
class TicketInsightService
{
    /** A ticket is "due soon" when its deadline is today or within this many days. */
    public const SOON_DAYS = 3;

    /** The health card turns "at risk" when this share (or more) of the tickets that have a deadline is overdue. */
    public const AT_RISK_OVERDUE_PERCENT = 20;

    /** A ticket that waits (on operations, on the customer, or on hold) counts as "stalled" after this many days. */
    public const LONG_STALLED_DAYS = 7;

    /**
     * Counter card: open tickets, how many are critical / unassigned / overdue, and the viewer's OWN drafts
     * (a draft is private to its creator, so nobody sees another person's count). With a viewer, every number counts
     * only the tickets that person may see (Ticket::visibleTo); null counts every ticket.
     *
     * @return array{total:int,critical:int,unassigned:int,overdue:int,drafts:int}
     */
    public function openCard(?User $viewer): array
    {
        return [
            'total' => $this->tickets($viewer)->open()->count(),
            'critical' => $this->tickets($viewer)->open()->where('priority', Priority::Critical->value)->count(),
            'unassigned' => $this->tickets($viewer)->open()->whereDoesntHave('assignees')->count(),
            'overdue' => (int) ($this->deadlineRow($this->tickets($viewer)->open()->toBase(), 'due_date')->overdue ?? 0),
            'drafts' => $viewer === null ? 0 : Ticket::query()
                ->where('status', TicketStatus::Draft->value)
                ->where('created_by', $viewer->getKey())
                ->count(),
        ];
    }

    /**
     * Deadline health of every open ticket:
     *  - overdue:     the deadline has passed (see the class note for date-only deadlines)
     *  - soon:        deadline from now until the end of today + SOON_DAYS
     *  - on_time:     deadline later than that
     *  - no_deadline: no due date
     *
     * @param  ?User  $viewer  When set, only the tickets this person may see (Ticket::visibleTo) are counted; null counts every ticket.
     * @return array{on_time:int,soon:int,overdue:int,no_deadline:int,total:int,overdue_percent:int,level:string,long_stalled:int}
     */
    public function health(?User $viewer = null): array
    {
        $row = $this->deadlineRow($this->tickets($viewer)->open()->toBase(), 'due_date');

        $overdue = (int) ($row->overdue ?? 0);
        $soon = (int) ($row->soon ?? 0);
        $onTime = (int) ($row->on_time ?? 0);
        $noDeadline = (int) ($row->no_deadline ?? 0);
        $dated = $overdue + $soon + $onTime;

        return [
            'on_time' => $onTime,
            'soon' => $soon,
            'overdue' => $overdue,
            'no_deadline' => $noDeadline,
            'total' => $dated + $noDeadline,
            'overdue_percent' => $dated > 0 ? (int) round($overdue / $dated * 100) : 0,
            'level' => $dated > 0 && $overdue * 100 >= self::AT_RISK_OVERDUE_PERCENT * $dated ? 'at_risk' : 'healthy',
            'long_stalled' => $this->longStalled($viewer),
        ];
    }

    /**
     * Open work per ACTIVE assignee (a ticket with two assignees counts for both), most overdue first.
     * Read-only: assigning stays on the ticket itself, under TicketPolicy::update.
     *
     * @param  ?User  $viewer  When set, only the tickets this person may see (Ticket::visibleTo) are counted; null counts every ticket.
     * @return array{rows: Collection<int, array<string, mixed>>, unassigned: int}
     */
    public function workload(?User $viewer = null): array
    {
        [$sql, $bindings] = $this->deadlineCounters('tickets.due_date');

        $rows = DB::table('ticket_assignee')
            ->join('tickets', 'tickets.id', '=', 'ticket_assignee.ticket_id')
            ->join('users', 'users.id', '=', 'ticket_assignee.user_id')
            ->whereNull('tickets.deleted_at')
            ->whereNull('users.deleted_at')
            ->when($viewer, fn ($q, User $v) => $q->whereIn('ticket_assignee.ticket_id', Ticket::query()->visibleTo($v)->select('tickets.id')))
            ->where('users.is_active', true)
            ->whereNotIn('tickets.status', $this->notOpen())
            ->groupBy('users.id', 'users.name')
            ->selectRaw(
                'users.id as user_id, users.name as name, count(*) as open_tickets,
                 sum(case when tickets.status = ? then 1 else 0 end) as in_progress,
                 sum(case when tickets.status in (?, ?, ?) then 1 else 0 end) as waiting, '.$sql,
                [TicketStatus::InProgress->value, ...$this->waitingStatuses(), ...$bindings],
            )
            ->get()
            ->map(fn (object $r): array => [
                'user_id' => (int) $r->user_id,
                'name' => (string) $r->name,
                'open' => (int) $r->open_tickets,
                'in_progress' => (int) $r->in_progress,
                'waiting' => (int) $r->waiting,
                'soon' => (int) $r->soon,
                'overdue' => (int) $r->overdue,
            ])
            ->sortBy([['overdue', 'desc'], ['open', 'desc'], ['name', 'asc']])
            ->values();

        return [
            'rows' => $rows,
            'unassigned' => $this->tickets($viewer)->open()->whereDoesntHave('assignees')->count(),
        ];
    }

    /**
     * The PHP twin of the SQL above, used by tests (and by the countdown) so both always agree.
     *
     * @return 'no_deadline'|'overdue'|'soon'|'on_time'
     */
    public static function classify(?CarbonInterface $due, ?CarbonInterface $now = null): string
    {
        if ($due === null) {
            return 'no_deadline';
        }

        $now ??= now();
        $dateOnly = $due->format('H:i:s') === '00:00:00';

        if ($dateOnly ? $due->lt($now->copy()->startOfDay()) : $due->lt($now)) {
            return 'overdue';
        }

        return $due->lt($now->copy()->startOfDay()->addDays(self::SOON_DAYS + 1)) ? 'soon' : 'on_time';
    }

    /** Waiting tickets whose current status is at least LONG_STALLED_DAYS old (taken from the status history). */
    private function longStalled(?User $viewer = null): int
    {
        return $this->tickets($viewer)->open()
            ->whereIn('status', $this->waitingStatuses())
            ->whereRaw(
                '(select max(h.created_at) from ticket_status_histories h where h.ticket_id = tickets.id and h.to_status = tickets.status) <= ?',
                [now()->subDays(self::LONG_STALLED_DAYS)],
            )
            ->count();
    }

    /**
     * @param  \Illuminate\Database\Query\Builder  $query
     */
    private function deadlineRow($query, string $column): object
    {
        [$sql, $bindings] = $this->deadlineCounters($column);

        return $query->selectRaw($sql, $bindings)->first() ?? (object) [];
    }

    /**
     * SQL counters for overdue / soon / on_time / no_deadline (the twin of classify()).
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private function deadlineCounters(string $column): array
    {
        $now = now();
        $today = $now->copy()->startOfDay();
        $soonLimit = $today->copy()->addDays(self::SOON_DAYS + 1);

        $dateOnly = "time({$column}) = '00:00:00'";
        $late = "({$column} is not null and (({$dateOnly} and {$column} < ?) or (not ({$dateOnly}) and {$column} < ?)))";

        $sql = "coalesce(sum(case when {$column} is null then 1 else 0 end), 0) as no_deadline, "
            ."coalesce(sum(case when {$late} then 1 else 0 end), 0) as overdue, "
            ."coalesce(sum(case when {$column} is not null and {$column} < ? and not {$late} then 1 else 0 end), 0) as soon, "
            ."coalesce(sum(case when {$column} >= ? then 1 else 0 end), 0) as on_time";

        return [$sql, [$today, $now, $soonLimit, $today, $now, $soonLimit]];
    }

    /**
     * Every ticket query of this class starts here: scoped to what $viewer may see, or unscoped when there is no viewer.
     *
     * @return Builder<Ticket>
     */
    private function tickets(?User $viewer): Builder
    {
        return Ticket::query()->when($viewer, fn (Builder $q, User $v) => $q->visibleTo($v));
    }

    /** @return list<string> */
    private function waitingStatuses(): array
    {
        return [
            TicketStatus::WaitingForOperations->value,
            TicketStatus::WaitingForCustomerResponse->value,
            TicketStatus::OnHold->value,
        ];
    }

    /** @return list<string> */
    private function notOpen(): array
    {
        return [TicketStatus::Resolved->value, TicketStatus::Archived->value, TicketStatus::Draft->value];
    }
}
