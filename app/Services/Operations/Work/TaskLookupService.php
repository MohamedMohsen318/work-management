<?php

declare(strict_types=1);

namespace App\Services\Operations\Work;

use App\Enums\UserRole;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Reference lists for the tasks screens, limited to what the signed-in person may see and use.
 * LookupService (shared) is untouched: it still returns everyone, tasks just no longer use it for people and teams.
 *
 * Admins and project managers get everything. A member gets their own team and the people of that team
 * (plus, on a task page, the people already on that task: they are already visible there, so nothing leaks).
 */
class TaskLookupService
{
    /** Teams the viewer can pick for a task. $task adds the task's own team so the page can display it. @return Collection<int, Team> */
    public function teams(User $viewer, ?Task $task = null): Collection
    {
        $query = Team::query()->orderBy('name');

        if ($viewer->role !== UserRole::Owner) {
            $ids = array_filter([$viewer->team_id, $task?->team_id]);
            $query->whereIn('id', $ids === [] ? [0] : array_values($ids));
        }

        return $query->get();
    }

    /**
     * People the viewer can see in a task form or filter.
     * $teamId narrows a member's list to that team (a manager's list stays complete); $task keeps its current assignees.
     *
     * @return Collection<int, User>
     */
    public function users(User $viewer, ?Task $task = null, ?int $teamId = null): Collection
    {
        $query = User::query()->active()->orderBy('name');

        if ($viewer->role !== UserRole::Owner) {
            $team = $teamId ?? $viewer->team_id;
            $current = $task?->assignees()->pluck('users.id')->all() ?? [];

            $query->where(function ($q) use ($team, $current, $viewer): void {
                $q->where('users.id', $viewer->id);

                if ($team !== null) {
                    $q->orWhere('users.team_id', $team);
                }

                if ($current !== []) {
                    $q->orWhereIn('users.id', $current);
                }
            });
        }

        return $query->get();
    }
}
