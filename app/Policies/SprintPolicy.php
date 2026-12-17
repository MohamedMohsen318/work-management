<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Sprint;
use App\Models\User;
use App\Support\TeamKinds;

/**
 * Who may do what with a sprint (paper 3.3): the owner, and the technical manager inside their own team. Operations
 * has no sprint at all, and no member does.
 */
class SprintPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Out-of-scope sprints never get here through a URL (route binding answers 404); this keeps every other caller honest. */
    public function view(User $user, Sprint $sprint): bool
    {
        return $sprint->canBeSeenBy($user);
    }

    public function create(User $user): bool
    {
        return $this->plans($user);
    }

    public function update(User $user, Sprint $sprint): bool
    {
        return $this->plansTeam($user, $sprint);
    }

    public function complete(User $user, Sprint $sprint): bool
    {
        return $this->plansTeam($user, $sprint);
    }

    public function cancel(User $user, Sprint $sprint): bool
    {
        return $this->plansTeam($user, $sprint);
    }

    public function activate(User $user, Sprint $sprint): bool
    {
        return $this->plansTeam($user, $sprint);
    }

    public function delete(User $user, Sprint $sprint): bool
    {
        return $user->role === UserRole::Owner;
    }

    private function plans(User $user): bool
    {
        return $user->role === UserRole::Owner || $user->role === UserRole::TechnicalTeamManager;
    }

    private function plansTeam(User $user, Sprint $sprint): bool
    {
        if ($user->role === UserRole::Owner) {
            return true;
        }

        return $user->role === UserRole::TechnicalTeamManager
            && $user->team_id !== null
            && (int) $sprint->team_id === (int) $user->team_id
            && TeamKinds::ofUser($user) === TeamKinds::ofTeam($sprint->team);
    }
}
