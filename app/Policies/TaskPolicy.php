<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Task;
use App\Models\User;
use App\Services\Operations\Work\TaskTeamGuard;
use App\Services\Teams\TeamKinds;

class TaskPolicy
{
    public function __construct(private readonly TaskTeamGuard $guard) {}

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Task $task): bool
    {
        return $task->canBeSeenBy($user) || $this->strandedOnTicket($user, $task);
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Owner || TeamKinds::isManager($user);
    }

    public function update(User $user, Task $task): bool
    {
        return $user->role === UserRole::Owner || $this->managesTask($user, $task);
    }

    public function plan(User $user, ?Task $task = null): bool
    {
        return $this->guard->canPlanSprints($user);
    }

    public function complete(User $user, Task $task): bool
    {
        if ($user->role === UserRole::Owner || $this->managesTask($user, $task)) {
            return true;
        }

        return $user->team_id !== null
            && (int) $task->team_id === (int) $user->team_id
            && $task->assignees()->whereKey($user->getKey())->exists();
    }

    public function moveStalled(User $user, Task $task): bool
    {
        return $this->guard->canPlanSprints($user);
    }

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

    private function strandedOnTicket(User $user, Task $task): bool
    {
        $ticket = $task->ticket;

        return $ticket !== null
            && $user->team_id !== null
            && (int) $ticket->team_id === (int) $user->team_id
            && (int) $task->team_id !== (int) $user->team_id;
    }
}
