<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Company;
use App\Models\User;

/**
 * Who may do what with a company (document 3.3): every role reads a company; the owner and the operations manager
 * create, edit, end and merge one.
 *
 * Until phase 2 introduces the five roles, "owner and operations manager" is the two roles that manage projects
 * today (admin and project manager). Phase 2 re-points this policy at the new roles; the abilities do not change.
 */
class CompanyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->canWork();
    }

    public function view(User $user, Company $company): bool
    {
        return $user->role->canWork();
    }

    public function create(User $user): bool
    {
        return $user->canManageProjects();
    }

    public function update(User $user, Company $company): bool
    {
        return $user->canManageProjects();
    }

    public function changeStatus(User $user, Company $company): bool
    {
        return $user->canManageProjects();
    }

    /** Deleting is refused while the company still holds a ticket that is not archived (2.9). */
    public function delete(User $user, Company $company): bool
    {
        return $user->canManageProjects() && ! $company->hasLiveTickets();
    }

    public function merge(User $user, Company $company): bool
    {
        return $user->canManageProjects();
    }
}
