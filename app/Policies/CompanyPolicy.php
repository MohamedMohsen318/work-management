<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Company $company): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $this->writes($user);
    }

    public function update(User $user, Company $company): bool
    {
        return $this->writes($user);
    }

    public function changeStatus(User $user, Company $company): bool
    {
        return $this->writes($user);
    }

    public function delete(User $user, Company $company): bool
    {
        return $this->writes($user) && ! $company->hasLiveTickets();
    }

    public function merge(User $user, Company $company): bool
    {
        return $this->writes($user);
    }

    private function writes(User $user): bool
    {
        return in_array($user->role, [UserRole::Owner, UserRole::OperationsTeamManager], true);
    }
}
