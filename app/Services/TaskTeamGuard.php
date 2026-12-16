<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\TaskScopeException;
use App\Models\User;

/**
 * Who may put a task in which team, move it, plan it into a sprint and assign it to whom.
 *
 * Admins and project managers keep every power they had. A team member works inside their own team only:
 * they create tasks for it, cannot move a task to another team, cannot place a task in a sprint (planning is
 * for managers, like the backlog) and can only assign people of the task's team.
 *
 * One class so the form requests (first line, 403 / validation error) and TaskService (second line, the same
 * rule for any other caller) can never disagree.
 */
class TaskTeamGuard
{
    /**
     * The one "management" rule: changing a task's team, planning it into a sprint and assigning anybody are for admins
     * and project managers. The two assert methods below differ only in the exception they throw.
     */
    public function canManage(User $actor): bool
    {
        return $actor->canManageProjects();
    }

    /** May $actor create a task for, or work on a task of, team $teamId? */
    public function canUseTeam(User $actor, int $teamId): bool
    {
        if ($this->canManage($actor)) {
            return true;
        }

        return $actor->role->canWork() && $actor->team_id !== null && $actor->team_id === $teamId;
    }

    /**
     * The ids in $assigneeIds that $actor may NOT assign to a task of team $teamId. Empty = all fine.
     * People already on the task ($keepIds) stay allowed, so editing a task never silently drops someone a manager assigned.
     *
     * @param  list<int|string>  $assigneeIds
     * @param  list<int|string>  $keepIds
     * @return list<int>
     */
    public function foreignAssignees(User $actor, int $teamId, array $assigneeIds, array $keepIds = []): array
    {
        if ($this->canManage($actor)) {
            return [];
        }

        $wanted = array_values(array_unique(array_map('intval', $assigneeIds)));
        $candidates = array_values(array_diff($wanted, array_map('intval', $keepIds)));

        if ($candidates === []) {
            return [];
        }

        $allowed = User::query()->whereIn('id', $candidates)->where('team_id', $teamId)
            ->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        return array_values(array_diff($candidates, $allowed));
    }

    /** @throws TaskScopeException */
    public function assertCanUseTeam(User $actor, int $teamId): void
    {
        if (! $this->canUseTeam($actor, $teamId)) {
            throw TaskScopeException::teamNotAllowed();
        }
    }

    /** Changing the team of an existing task is a management decision. @throws TaskScopeException */
    public function assertCanChangeTeam(User $actor): void
    {
        if (! $this->canManage($actor)) {
            throw TaskScopeException::teamChangeNotAllowed();
        }
    }

    /** Putting a task into a sprint (at creation or later) is for admins and project managers only. @throws TaskScopeException */
    public function assertCanPlanSprint(User $actor): void
    {
        if (! $this->canManage($actor)) {
            throw TaskScopeException::sprintForManagersOnly();
        }
    }

    /**
     * @param  list<int|string>  $assigneeIds
     * @param  list<int|string>  $keepIds
     *
     * @throws TaskScopeException
     */
    public function assertCanAssign(User $actor, int $teamId, array $assigneeIds, array $keepIds = []): void
    {
        if ($this->foreignAssignees($actor, $teamId, $assigneeIds, $keepIds) !== []) {
            throw TaskScopeException::assigneesOutsideTeam();
        }
    }
}
