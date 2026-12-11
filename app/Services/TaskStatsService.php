<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Support\Percent;

/**
 * Header cards of the tasks list, computed ONLY over the tasks the person may see (Task::visibleTo).
 * Same numbers and shape as StatsService::tasks(), which counts every task and so would leak the existence of
 * other teams' work to members through the counters.
 */
class TaskStatsService
{
    /** @return array<string, array{value:int, delta:?string}> */
    public function for(User $viewer): array
    {
        $week = now()->subDays(7);
        $twoWeeks = now()->subDays(14);
        $visible = fn () => Task::query()->visibleTo($viewer);

        $active = $visible()->unfinished()->count();
        $activeThen = $visible()->where('created_at', '<=', $week)->where(fn ($q) => $q->whereNull('completed_at')->orWhere('completed_at', '>', $week))->count();

        $blocked = $visible()->where('status', TaskStatus::Blocked->value)->count();
        // Approximation (as in StatsService): tasks that were already blocked a week ago and still are.
        $blockedThen = $visible()->where('status', TaskStatus::Blocked->value)->where('blocked_at', '<=', $week)->count();

        return [
            'active' => $this->card($active, $activeThen),
            'completed' => $this->card($visible()->where('completed_at', '>=', $week)->count(), $visible()->whereBetween('completed_at', [$twoWeeks, $week])->count()),
            'blocked' => $this->card($blocked, $blockedThen),
            'overdue' => $this->card(
                $visible()->overdue()->count(),
                $visible()->unfinished()->whereNotNull('due_date')->whereDate('due_date', '<', $week->toDateString())->where('created_at', '<=', $week)->count(),
            ),
        ];
    }

    /** @return array{value:int, delta:?string} */
    private function card(int $value, int $previous): array
    {
        return ['value' => $value, 'delta' => Percent::change($value, $previous, 0)];
    }
}
