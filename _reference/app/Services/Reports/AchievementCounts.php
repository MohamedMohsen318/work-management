<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Task;
use App\Models\Ticket;
use Carbon\CarbonImmutable;

/**
 * Achievement counts for many employees at once (the users page).
 *
 * Definition, the same as AchievementReportBuilder:
 *  achievement = tickets resolved + tasks completed inside the period, credited by assignment
 *  (every current assignee gets the item). A reopened item no longer counts, and neither does a deleted one.
 *  The period is today and the 6 (or 29) days before it, in Cairo time.
 */
final class AchievementCounts
{
    public const PERIODS = [7, 30];

    /**
     * @param  list<int>  $userIds
     * @return array<int, array<int, array{tickets: int, tasks: int, total: int}>> user id => days => counts
     */
    public function forUsers(array $userIds): array
    {
        $now = CarbonImmutable::now(AchievementReport::TIMEZONE);
        $timezone = (string) config('app.timezone');
        $result = [];

        foreach (self::PERIODS as $days) {
            $period = [$now->startOfDay()->subDays($days - 1)->setTimezone($timezone), $now->setTimezone($timezone)];

            foreach ($this->between($userIds, $period) as $id => $counts) {
                $result[$id][$days] = $counts;
            }
        }

        return $result;
    }

    /**
     * @param  list<int>  $userIds
     * @param  array{CarbonImmutable, CarbonImmutable}  $period  both ends included, in the application time zone
     * @return array<int, array{tickets: int, tasks: int, total: int}> user id => counts
     */
    public function between(array $userIds, array $period): array
    {
        $tickets = Ticket::query()
            ->join('ticket_assignee', 'ticket_assignee.ticket_id', '=', 'tickets.id')
            ->whereIn('ticket_assignee.user_id', $userIds)
            ->whereBetween('tickets.resolved_at', $period)
            ->selectRaw('ticket_assignee.user_id as user_id, count(*) as total')
            ->groupBy('ticket_assignee.user_id')
            ->toBase()->pluck('total', 'user_id');

        $tasks = Task::query()
            ->join('task_assignee', 'task_assignee.task_id', '=', 'tasks.id')
            ->whereIn('task_assignee.user_id', $userIds)
            ->whereBetween('tasks.completed_at', $period)
            ->selectRaw('task_assignee.user_id as user_id, count(*) as total')
            ->groupBy('task_assignee.user_id')
            ->toBase()->pluck('total', 'user_id');

        $result = [];

        foreach ($userIds as $id) {
            $t = (int) ($tickets[$id] ?? 0);
            $k = (int) ($tasks[$id] ?? 0);
            $result[$id] = ['tickets' => $t, 'tasks' => $k, 'total' => $t + $k];
        }

        return $result;
    }
}
