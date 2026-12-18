<?php

declare(strict_types=1);

namespace App\Services\Operations\Work;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Services\Reports\Percent;

class TaskStatsService
{
    /** @return array<string, array{value:int, delta:?string}> */
    public function for(User $viewer): array
    {
        $week = now()->subDays(7);
        $twoWeeks = now()->subDays(14);
        $visible = fn () => Task::query()->visibleTo($viewer);

        $active = $visible()->countsAsOpen()->count();
        $activeThen = $visible()->openAt($week)->count();

        $blocked = $visible()->where('status', TaskStatus::Blocked->value)->count();

        $blockedThen = $visible()->where('status', TaskStatus::Blocked->value)->where('blocked_at', '<=', $week)->count();

        return [
            'active' => $this->card($active, $activeThen),
            'completed' => $this->card($visible()->where('completed_at', '>=', $week)->count(), $visible()->whereBetween('completed_at', [$twoWeeks, $week])->count()),
            'blocked' => $this->card($blocked, $blockedThen),
            'overdue' => $this->card(
                $visible()->overdue()->count(),
                $visible()->countsAsOpen()->dueBefore($week)->where('created_at', '<=', $week)->count(),
            ),
        ];
    }

    /** @return array{value:int, delta:?string} */
    protected function card(int $value, int $previous): array
    {
        return ['value' => $value, 'delta' => Percent::change($value, $previous, 0)];
    }
}
