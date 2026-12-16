<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Task;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one definition of "achievement", used by AchievementReportBuilder (one employee, with the items) and
 * AchievementCounts (many employees, counts only):
 *  - a ticket whose resolved_at, or a task whose completed_at, falls inside the period (both are cleared on
 *    reopening, so a reopened item stops counting; a deleted one never matches);
 *  - credited to every CURRENT assignee: the audit trail does not store who was assigned at that moment.
 *
 * Every column is qualified, because the counting queries join the assignee tables.
 */
final class AchievementQuery
{
    public function __construct(private readonly AchievementScope $scope) {}

    /** @return Builder<Ticket> the tickets assigned to someone in scope */
    public function tickets(): Builder
    {
        return Ticket::query()->whereHas('assignees', fn (Builder $q) => $q->whereIn('users.id', $this->scope->userIds));
    }

    /** @return Builder<Task> the tasks assigned to someone in scope */
    public function tasks(): Builder
    {
        return Task::query()->whereHas('assignees', fn (Builder $q) => $q->whereIn('users.id', $this->scope->userIds));
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     * @return Builder<Ticket>
     */
    public function ticketsDone(array $period): Builder
    {
        return $this->tickets()->whereBetween('tickets.resolved_at', $period);
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     * @return Builder<Task>
     */
    public function tasksDone(array $period): Builder
    {
        return $this->tasks()->whereBetween('tasks.completed_at', $period);
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     * @return array<int, int> user id => tickets resolved in the period
     */
    public function ticketsDoneByUser(array $period): array
    {
        return Ticket::query()
            ->whereBetween('tickets.resolved_at', $period)
            ->join('ticket_assignee', 'ticket_assignee.ticket_id', '=', 'tickets.id')
            ->whereIn('ticket_assignee.user_id', $this->scope->userIds)
            ->selectRaw('ticket_assignee.user_id as user_id, count(*) as total')
            ->groupBy('ticket_assignee.user_id')
            ->toBase()->pluck('total', 'user_id')->all();
    }

    /**
     * @param  array{CarbonImmutable, CarbonImmutable}  $period
     * @return array<int, int> user id => tasks completed in the period
     */
    public function tasksDoneByUser(array $period): array
    {
        return Task::query()
            ->whereBetween('tasks.completed_at', $period)
            ->join('task_assignee', 'task_assignee.task_id', '=', 'tasks.id')
            ->whereIn('task_assignee.user_id', $this->scope->userIds)
            ->selectRaw('task_assignee.user_id as user_id, count(*) as total')
            ->groupBy('task_assignee.user_id')
            ->toBase()->pluck('total', 'user_id')->all();
    }
}
