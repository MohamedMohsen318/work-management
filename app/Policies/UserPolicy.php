<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Owner;
    }

    public function update(User $user, User $target): bool
    {
        return $user->role === UserRole::Owner && $user->isNot($target);
    }

    public function viewActivityLog(User $user): bool
    {
        return true;
    }

    public function viewReports(User $user): bool
    {
        return true;
    }

    public function exportReports(User $user): bool
    {
        return $this->viewReports($user);
    }

    public function viewAchievement(User $user, User $target): bool
    {
        return $user->is($target) || $user->role === UserRole::Owner;
    }
}
