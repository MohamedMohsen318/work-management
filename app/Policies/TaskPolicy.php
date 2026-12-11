<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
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

        return $user->role->canWork() && ($task->created_by === $user->id || $task->assignees()->whereKey($user->id)->exists());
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
