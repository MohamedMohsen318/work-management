<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * The tickets and tasks assigned to one employee, with their counters.
 * Drafts are not work yet (and a draft ticket is private), and a cancelled task is no longer work,
 * so neither is listed or counted. That keeps total = open + finished.
 *
 * @phpstan-type Counts array{total: int, open: int, overdue: int, done: int}
 */
class EmployeeWork
{
    public const PER_PAGE = 10;

    /**
     * @return array{counts: array{tickets: Counts, tasks: Counts}, tickets: LengthAwarePaginator, tasks: LengthAwarePaginator}
     */
    public function for(User $user): array
    {
        $closed = $this->closedTicketStatuses();
        $marks = implode(', ', array_fill(0, count($closed), '?'));

        return [
            'counts' => $this->counts($user),
            'tickets' => $this->tickets($user)->with('team')
                ->orderByRaw("case when tickets.status in ({$marks}) then 1 else 0 end", $closed)
                ->orderByDesc('tickets.updated_at')->orderByDesc('tickets.id')
                ->paginate(self::PER_PAGE, ['*'], 'tickets_page')->withQueryString(),
            'tasks' => $this->tasks($user)->with('team')
                ->orderByRaw('case when tasks.status = ? then 1 else 0 end', [TaskStatus::Completed->value])
                ->orderByDesc('tasks.updated_at')->orderByDesc('tasks.id')
                ->paginate(self::PER_PAGE, ['*'], 'tasks_page')->withQueryString(),
        ];
    }

    /**
     * All eight counters in ONE query: a row of scalar sub-selects, each built from the same relation and scopes the
     * lists use, so a counter cannot drift from its definition.
     *
     * @return array{tickets: Counts, tasks: Counts}
     */
    public function counts(User $user): array
    {
        $count = fn (Relation $relation) => $relation->toBase()->selectRaw('count(*)');

        $row = DB::query()
            ->selectSub($count($this->tickets($user)), 'tickets_total')
            ->selectSub($count($this->tickets($user)->open()), 'tickets_open')
            ->selectSub($count($this->tickets($user)->overdue()), 'tickets_overdue')
            ->selectSub($count($this->tickets($user)->whereIn('tickets.status', $this->closedTicketStatuses())), 'tickets_done')
            ->selectSub($count($this->tasks($user)), 'tasks_total')
            ->selectSub($count($this->tasks($user)->unfinished()), 'tasks_open')
            ->selectSub($count($this->tasks($user)->overdue()), 'tasks_overdue')
            ->selectSub($count($this->tasks($user)->where('tasks.status', TaskStatus::Completed->value)), 'tasks_done')
            ->first();

        $of = fn (string $kind): array => [
            'total' => (int) $row->{$kind.'_total'},
            'open' => (int) $row->{$kind.'_open'},
            'overdue' => (int) $row->{$kind.'_overdue'},
            'done' => (int) $row->{$kind.'_done'},
        ];

        return ['tickets' => $of('tickets'), 'tasks' => $of('tasks')];
    }

    private function tickets(User $user): BelongsToMany
    {
        return $user->assignedTickets()->where('tickets.status', '!=', TicketStatus::Draft->value);
    }

    private function tasks(User $user): BelongsToMany
    {
        return $user->assignedTasks()->whereNotIn('tasks.status', [TaskStatus::Draft->value, TaskStatus::Cancelled->value]);
    }

    /** @return list<string> the ticket statuses that count as finished, from TicketStatus::isClosed() */
    private function closedTicketStatuses(): array
    {
        return array_values(array_map(
            fn (TicketStatus $s): string => $s->value,
            array_filter(TicketStatus::cases(), fn (TicketStatus $s): bool => $s->isClosed()),
        ));
    }
}
