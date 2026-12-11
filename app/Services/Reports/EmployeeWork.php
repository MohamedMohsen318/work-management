<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The tickets and tasks assigned to one employee, with their counters.
 * Drafts are not work yet (and a draft ticket is private), and a cancelled task is no longer work,
 * so neither is listed or counted. That keeps total = open + finished.
 */
class EmployeeWork
{
    public const PER_PAGE = 10;

    /**
     * @return array{counts: array{tickets: array<string, int>, tasks: array<string, int>}, tickets: LengthAwarePaginator, tasks: LengthAwarePaginator}
     */
    public function for(User $user): array
    {
        return [
            'counts' => [
                'tickets' => [
                    'total' => $this->tickets($user)->count(),
                    'open' => $this->tickets($user)->open()->count(),
                    'overdue' => $this->tickets($user)->overdue()->count(),
                    'done' => $this->tickets($user)->whereIn('status', $this->closedTicketStatuses())->count(),
                ],
                'tasks' => [
                    'total' => $this->tasks($user)->count(),
                    'open' => $this->tasks($user)->unfinished()->count(),
                    'overdue' => $this->tasks($user)->overdue()->count(),
                    'done' => $this->tasks($user)->where('status', TaskStatus::Completed->value)->count(),
                ],
            ],
            'tickets' => $this->tickets($user)->with('team')
                ->orderByRaw('case when tickets.status in (?, ?) then 1 else 0 end', $this->closedTicketStatuses())
                ->orderByDesc('tickets.updated_at')->orderByDesc('tickets.id')
                ->paginate(self::PER_PAGE, ['*'], 'tickets_page')->withQueryString(),
            'tasks' => $this->tasks($user)->with('team')
                ->orderByRaw('case when tasks.status = ? then 1 else 0 end', [TaskStatus::Completed->value])
                ->orderByDesc('tasks.updated_at')->orderByDesc('tasks.id')
                ->paginate(self::PER_PAGE, ['*'], 'tasks_page')->withQueryString(),
        ];
    }

    private function tickets(User $user): BelongsToMany
    {
        return $user->assignedTickets()->where('tickets.status', '!=', TicketStatus::Draft->value);
    }

    private function tasks(User $user): BelongsToMany
    {
        return $user->assignedTasks()->whereNotIn('tasks.status', [TaskStatus::Draft->value, TaskStatus::Cancelled->value]);
    }

    /** @return list<string> */
    private function closedTicketStatuses(): array
    {
        return [TicketStatus::Resolved->value, TicketStatus::Archived->value];
    }
}
