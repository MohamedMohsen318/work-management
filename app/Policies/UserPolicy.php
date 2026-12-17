<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Accounts, the activity log, the report pages and the achievement report (paper 3.3).
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Owner;
    }

    /** The owner manages accounts, but never their own role/status (prevents locking the last owner out). */
    public function update(User $user, User $target): bool
    {
        return $user->role === UserRole::Owner && $user->isNot($target);
    }

    /**
     * The central change log is readable by everybody; the page itself narrows the rows (the owner everything, a
     * manager their team, a member their own items).
     */
    public function viewActivityLog(User $user): bool
    {
        return true;
    }

    /** Every role has reports now: the report scopes its own rows. */
    public function viewReports(User $user): bool
    {
        return true;
    }

    /**
     * Export is not its own privilege: it mirrors the report's own scope, so there is no state where somebody can read
     * a report and not download the same rows (paper 3.3, 3.6).
     */
    public function exportReports(User $user): bool
    {
        return $this->viewReports($user);
    }

    /** An achievement report is visible to its owner and to the project owner. */
    public function viewAchievement(User $user, User $target): bool
    {
        return $user->is($target) || $user->role === UserRole::Owner;
    }
}
