<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The one place that answers "which team, which assignees and which followers may THIS person put on a ticket".
 * Admins and project managers (canManageProjects, the existing permission) are not limited to a team; everyone
 * else works inside their own team, plus the team the ticket already belongs to. Nothing here grants a new power.
 */
class TicketScope
{
    /** May $actor put this ticket in $teamId? Keeping the ticket's current team is always fine. */
    public function mayUseTeam(User $actor, int $teamId, ?Ticket $ticket = null): bool
    {
        if ($actor->canManageProjects()) {
            return true;
        }

        if (! $actor->role->canWork()) {
            return false;
        }

        return ($actor->team_id !== null && (int) $actor->team_id === $teamId)
            || ($ticket !== null && (int) $ticket->team_id === $teamId);
    }

    /**
     * An assignee is a working (non client) member of the ticket's team. A person who already holds the ticket keeps
     * it only while the team does not change, so editing other fields never silently drops them.
     */
    public function mayAssign(User $candidate, int $teamId, ?Ticket $ticket = null): bool
    {
        if (! $candidate->role->canWork()) {
            return false;
        }

        if ($candidate->team_id !== null && (int) $candidate->team_id === $teamId && $candidate->is_active) {
            return true;
        }

        return $this->alreadyAssigned($candidate, $teamId, $ticket);
    }

    /**
     * A follower is an active account (staff or client) of the actor's team or of the ticket's team. Managers may add
     * any active account. Someone who already follows the ticket stays, whatever team or state they are in now.
     */
    public function mayFollow(User $actor, User $candidate, int $teamId, ?Ticket $ticket = null): bool
    {
        if ($ticket !== null && $ticket->followers()->whereKey($candidate->getKey())->exists()) {
            return true;
        }

        if (! $candidate->is_active || ! $actor->role->canWork()) {
            return false;
        }

        if ($actor->canManageProjects()) {
            return true;
        }

        return $candidate->team_id !== null
            && in_array((int) $candidate->team_id, array_filter([(int) $actor->team_id, $teamId]), true);
    }

    /** Current assignees that would no longer fit if the ticket moved to $teamId. @return Collection<int, User> */
    public function misfits(Ticket $ticket, int $teamId): Collection
    {
        return $ticket->assignees()->get()->reject(
            fn (User $u): bool => $u->role !== UserRole::Stakeholder && (int) $u->team_id === $teamId,
        )->values();
    }

    private function alreadyAssigned(User $candidate, int $teamId, ?Ticket $ticket): bool
    {
        return $ticket !== null
            && (int) $ticket->team_id === $teamId
            && $ticket->assignees()->whereKey($candidate->getKey())->exists();
    }
}
