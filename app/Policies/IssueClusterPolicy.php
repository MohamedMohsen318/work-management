<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\IssueCluster;
use App\Models\User;

/**
 * Who may work with recurrence clusters (paper 4.8.2). A cluster is a management view: it groups tickets across the
 * whole company, including a system cluster that holds several companies' tickets, so opening, editing, attaching and
 * closing one belongs to the owner and to both managers. Every other role still sees its own ticket's cluster on the
 * ticket page, which is the ticket's own data.
 */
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
