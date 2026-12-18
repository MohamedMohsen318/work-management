<?php

declare(strict_types=1);

namespace App\Services\Operations\Work;

use App\Enums\TaskStatus;
use App\Enums\TeamKind;
use App\Enums\UserRole;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Rules\TaskScopeException;
use App\Services\Rules\TaskTeamMismatchException;
use App\Services\Teams\TeamKinds;

class TaskTeamGuard
{
    public function canManage(User $actor): bool
    {
        return $actor->role === UserRole::Owner || TeamKinds::isManager($actor);
    }

    public function canPlanSprints(User $actor): bool
    {
        return $actor->role === UserRole::Owner || $actor->role === UserRole::TechnicalTeamManager;
    }

    public function canUseTeam(User $actor, int $teamId): bool
    {
        if ($actor->role === UserRole::Owner) {
            return true;
        }

        return $actor->team_id !== null && (int) $actor->team_id === $teamId;
    }

    /**
     * The ids in $assigneeIds that $actor may NOT assign to a task of team $teamId. Empty = all fine.
     * People already on the task ($keepIds) stay allowed, so editing a task never silently drops someone a manager
     * assigned. The owner may assign anybody.
     *
     * @param  list<int|string>  $assigneeIds
     * @param  list<int|string>  $keepIds
     * @return list<int>
     */
    public function foreignAssignees(User $actor, int $teamId, array $assigneeIds, array $keepIds = []): array
    {
        if ($actor->role === UserRole::Owner) {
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

    /** Changing the team of an existing task is refused for everybody, the owner included. @throws TaskScopeException */
    public function assertCanChangeTeam(User $actor): void
    {
        throw TaskScopeException::teamChangeNotAllowed();
    }

    /** Putting a task into a sprint (at creation or later) is technical planning. @throws TaskScopeException */
    public function assertCanPlanSprint(User $actor): void
    {
        if (! $this->canPlanSprints($actor)) {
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

    /**
     * A task is created with the ticket's current team.
     *
     * @throws TaskTeamMismatchException
     */
    public function assertSameTeamAsTicket(int $taskTeamId, Ticket $ticket): void
    {
        if ((int) $ticket->team_id === $taskTeamId) {
            return;
        }

        $ticketTeam = $ticket->team;
        $receiving = Team::query()->find($taskTeamId);

        throw new TaskTeamMismatchException(
            $ticketTeam === null ? '' : (string) $ticketTeam->name,
            $receiving === null ? '' : (string) $receiving->name,
        );
    }

    public function assertTeamUnchanged(Task $task, ?int $teamId): void
    {
        if ($teamId === null || (int) $task->team_id === $teamId) {
            return;
        }

        throw TaskScopeException::teamChangeNotAllowed();
    }

    public function holdsOpenTaskOn(Ticket $ticket, User $actor): bool
    {
        $kind = TeamKinds::ofUser($actor);

        if ($kind === null || $actor->team_id === null) {
            return false;
        }

        if (TeamKinds::ofTicket($ticket) === $kind) {
            return false;
        }

        return $ticket->tasks()
            ->where('tasks.team_id', $actor->team_id)
            ->whereIn('tasks.status', TaskStatus::valuesOf(TaskStatus::countsAsOpen()))
            ->exists();
    }

    public function kindOf(User $actor): ?TeamKind
    {
        return TeamKinds::ofUser($actor);
    }
}
