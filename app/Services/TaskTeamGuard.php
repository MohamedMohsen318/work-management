<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\TaskStatus;
use App\Enums\TeamKind;
use App\Enums\UserRole;
use App\Exceptions\TaskScopeException;
use App\Exceptions\TaskTeamMismatchException;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TeamKinds;

/**
 * Who may put a task in which team, move it, plan it into a sprint and assign it to whom, and the one rule that ties a
 * task to its ticket (paper 4.7).
 *
 * The owner keeps every power. A manager works inside their own team. A member works inside their own team but plans
 * nothing: creating and editing tasks is a manager's decision, completing one is the assignee's.
 *
 * The rule of 4.7, in one place: a task is created with the ticket's current team, and after creation its team is
 * immutable for everybody, the owner included. A handoff never cascades to tasks.
 *
 * One class so the form requests (first line, 403 / validation error) and TaskService (second line, the same rule for
 * any other caller) can never disagree.
 */
class TaskTeamGuard
{
    /** Changing a task's team, planning it into a sprint and assigning anybody are management decisions. */
    public function canManage(User $actor): bool
    {
        return $actor->role === UserRole::Owner || TeamKinds::isManager($actor);
    }

    /** Sprint planning is technical work only: the owner and the technical manager (paper 3.3, Q-8). */
    public function canPlanSprints(User $actor): bool
    {
        return $actor->role === UserRole::Owner || $actor->role === UserRole::TechnicalTeamManager;
    }

    /** May $actor create a task for, or work on a task of, team $teamId? */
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

    /** Changing the team of an existing task is refused for everybody, the owner included (paper 4.7). @throws TaskScopeException */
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
     * A task is created with the ticket's current team (paper 4.7).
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

    /** After creation the team never changes: a task that moves team is a different task with a different history. */
    public function assertTeamUnchanged(Task $task, ?int $teamId): void
    {
        if ($teamId === null || (int) $task->team_id === $teamId) {
            return;
        }

        throw TaskScopeException::teamChangeNotAllowed();
    }

    /**
     * The stranded window of paper 4.7: a team that holds an open task on a ticket it no longer owns keeps read-only
     * access to it. True when this person's team has at least one open task on the ticket while the ticket is held by
     * the other kind.
     */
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

    /** The kind of team a task is being worked by, for the read-only window. */
    public function kindOf(User $actor): ?TeamKind
    {
        return TeamKinds::ofUser($actor);
    }
}
