<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Admins manage accounts, but never their own role/status (prevents locking the last admin out). */
    public function update(User $user, User $target): bool
    {
        return $user->isAdmin() && $user->isNot($target);
    }

    /** The central change log covers everyone's actions, so it is for admins only. */
    public function viewActivityLog(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Report pages are for the people who work; a client has none (T-05). */
    public function viewReports(User $user): bool
    {
        return $user->role->canWork();
    }

    /** Ticket exports are for project managers and admins (T-05). */
    public function exportReports(User $user): bool
    {
        return $user->canManageProjects();
    }

    /** An achievement report is visible to its owner and to admins. */
    public function viewAchievement(User $user, User $target): bool
    {
        return $user->is($target) || $user->isAdmin();
    }
}
