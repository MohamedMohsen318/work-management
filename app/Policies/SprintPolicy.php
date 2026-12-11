<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Sprint;
use App\Models\User;

class SprintPolicy
{
    /** The sprints pages are internal work: clients (stakeholders) get 403 on them (T-02). */
    public function viewAny(User $user): bool
    {
        return $user->role->canWork();
    }

    /** Out-of-scope sprints never get here through a URL (route binding answers 404); this keeps every other caller honest. */
    public function view(User $user, Sprint $sprint): bool
    {
        return $sprint->canBeSeenBy($user);
    }

    public function create(User $user): bool
    {
        return $user->canManageProjects();
    }

    public function update(User $user, Sprint $sprint): bool
    {
        return $user->canManageProjects();
    }

    public function complete(User $user, Sprint $sprint): bool
    {
        return $user->canManageProjects();
    }

    public function delete(User $user, Sprint $sprint): bool
    {
        return $user->isAdmin();
    }
}
