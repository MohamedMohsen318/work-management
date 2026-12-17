<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Task;
use App\Models\User;
use App\Services\TaskTeamGuard;

class TaskPolicy
{
    public function __construct(private readonly TaskTeamGuard $guard) {}

    /** The tasks pages are internal work: clients (stakeholders) get 403 on them. */
    public function viewAny(User $user): bool
    {
        return $user->role->canWork();
    }

    /** Out-of-scope tasks never get here through a URL (route binding answers 404); this keeps every other caller honest. */
    public function view(User $user, Task $task): bool
    {
        return $task->canBeSeenBy($user);
    }

    public function create(User $user): bool
    {
        return $user->role->canWork();
    }

    public function update(User $user, Task $task): bool
    {
        if ($user->canManageProjects()) {
            return true;
        }

        return $user->role->canWork() && $task->isOwnedBy($user);
    }

    /**
     * Putting a task into a sprint and moving it to another team are planning decisions (same people as the backlog).
     * Callable on the class (can('plan', Task::class), for the create form) or on one task (can('plan', $task)).
     */
    public function plan(User $user, ?Task $task = null): bool
    {
        return $this->guard->canManage($user);
    }

    public function complete(User $user, Task $task): bool
    {
        return $this->update($user, $task);
    }

    /** Moving a stalled task to another sprint (or back to the backlog) is a planning decision: same people as the backlog. */
    public function moveStalled(User $user, Task $task): bool
    {
        return $user->canManageProjects();
    }

    public function comment(User $user, Task $task): bool
    {
        return $user->role->canWork() && $task->canBeSeenBy($user);
    }

    public function remind(User $user, Task $task): bool
    {
        return $user->role->canWork() && $task->canBeSeenBy($user);
    }

    public function attach(User $user, Task $task): bool
    {
        return $this->update($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $user->canManageProjects();
    }
}
