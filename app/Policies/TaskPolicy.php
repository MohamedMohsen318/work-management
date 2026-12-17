<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskTeamGuard;
use App\Support\TeamKinds;

/**
 * Who may do what with a task (paper 3.3). A manager plans and assigns inside their own team; a member completes the
 * tasks assigned to them; nobody moves a task between teams, the owner included (4.7).
 */
class TaskPolicy
{
    public function __construct(private readonly TaskTeamGuard $guard) {}

    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Out-of-scope tasks never get here through a URL (route binding answers 404); this keeps every other caller honest. */
    public function view(User $user, Task $task): bool
    {
        return $task->canBeSeenBy($user) || $this->strandedOnTicket($user, $task);
    }

    /** Creating a task is a manager's decision, inside their own team (paper 3.3). */
    public function create(User $user): bool
    {
        return $user->role === UserRole::Owner || TeamKinds::isManager($user);
    }

    public function update(User $user, Task $task): bool
    {
        return $user->role === UserRole::Owner || $this->managesTask($user, $task);
    }

    /**
     * Putting a task into a sprint is technical planning: the owner and the technical manager (Q-8). Callable on the
     * class (can('plan', Task::class), for the create form) or on one task (can('plan', $task)).
     */
    public function plan(User $user, ?Task $task = null): bool
    {
        return $this->guard->canPlanSprints($user);
    }

    /** Completing is the assignee's own work, or a manager of the task's team. */
    public function complete(User $user, Task $task): bool
    {
        if ($user->role === UserRole::Owner || $this->managesTask($user, $task)) {
            return true;
        }

        return $user->team_id !== null
            && (int) $task->team_id === (int) $user->team_id
            && $task->assignees()->whereKey($user->getKey())->exists();
    }

    /** Moving a stalled task to another sprint (or back to the backlog) is technical planning. */
    public function moveStalled(User $user, Task $task): bool
    {
        return $this->guard->canPlanSprints($user);
    }

    /** Assigning is a manager's decision, inside the task's own team (paper 3.3). */
    public function assign(User $user, Task $task): bool
    {
        return $user->role === UserRole::Owner || $this->managesTask($user, $task);
    }

    public function comment(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }

    public function remind(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }

    public function attach(User $user, Task $task): bool
    {
        return $this->update($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $user->role === UserRole::Owner || $this->managesTask($user, $task);
    }

    private function managesTask(User $user, Task $task): bool
    {
        return TeamKinds::isManager($user)
            && $user->team_id !== null
            && (int) $task->team_id === (int) $user->team_id
            && TeamKinds::ofUser($user) === TeamKinds::ofTeam($task->team);
    }

    /** The current team reads the stranded tasks of the previous team and touches nothing (paper 4.7). */
    private function strandedOnTicket(User $user, Task $task): bool
    {
        $ticket = $task->ticket;

        return $ticket !== null
            && $user->team_id !== null
            && (int) $ticket->team_id === (int) $user->team_id
            && (int) $task->team_id !== (int) $user->team_id;
    }
}
