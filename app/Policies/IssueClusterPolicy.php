<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\IssueCluster;
use App\Models\User;

class IssueClusterPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->manages($user);
    }

    public function view(User $user, IssueCluster $cluster): bool
    {
        return $this->manages($user);
    }

    public function create(User $user): bool
    {
        return $this->manages($user);
    }

    public function update(User $user, IssueCluster $cluster): bool
    {
        return $this->manages($user);
    }

    public function attach(User $user, IssueCluster $cluster): bool
    {
        return $this->manages($user);
    }

    public function close(User $user, IssueCluster $cluster): bool
    {
        return $this->manages($user);
    }

    public function delete(User $user, IssueCluster $cluster): bool
    {
        return $user->role === UserRole::Owner;
    }

    private function manages(User $user): bool
    {
        return in_array($user->role, [
            UserRole::Owner, UserRole::OperationsTeamManager, UserRole::TechnicalTeamManager,
        ], true);
    }
}
