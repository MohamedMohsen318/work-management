<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Carbon\CarbonImmutable;

/**
 * Achievement counts for many employees at once (the users page). The definition is AchievementQuery's, the same as
 * the exported report: tickets resolved + tasks completed inside the period, credited to every current assignee.
 */
final class AchievementCounts
{
    public const PERIODS = AchievementPeriod::DAYS;

    public function __construct(private readonly ReportClock $clock) {}

    /**
     * @param  list<int>  $userIds
     * @return array<int, array<int, array{tickets: int, tasks: int, total: int}>> user id => days => counts
     */
    public function forUsers(array $userIds): array
    {
        $now = $this->clock->now();
        $result = [];

        foreach (self::PERIODS as $days) {
            foreach ($this->between($userIds, AchievementPeriod::lastDays($days, $now)->stored()) as $id => $counts) {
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
        $query = new AchievementQuery(AchievementScope::users($userIds));
        $tickets = $query->ticketsDoneByUser($period);
        $tasks = $query->tasksDoneByUser($period);
        $result = [];

        foreach ($userIds as $id) {
            $t = (int) ($tickets[$id] ?? 0);
            $k = (int) ($tasks[$id] ?? 0);
            $result[$id] = ['tickets' => $t, 'tasks' => $k, 'total' => $t + $k];
        }

        return $result;
    }
}
