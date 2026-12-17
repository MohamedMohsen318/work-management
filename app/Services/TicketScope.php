<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TeamKinds;
use Illuminate\Support\Collection;

/**
 * The one place that answers "which team, which assignees and which followers may THIS person put on a ticket".
 *
 * The owner is not limited by a team. A manager and a member both work inside their own team, plus the team the
 * ticket already belongs to, so editing another field never silently drops somebody. Nothing here grants a power:
 * TicketPolicy decides whether the person may assign at all, this class decides who may be chosen (paper 3.2, 4.6).
 */
class TicketScope
{
    /** May $actor put this ticket in $teamId? Keeping the ticket's current team is always fine. */
    public function mayUseTeam(User $actor, int $teamId, ?Ticket $ticket = null): bool
    {
        if ($actor->role === UserRole::Owner) {
            return true;
        }

        return ($actor->team_id !== null && (int) $actor->team_id === $teamId)
            || ($ticket !== null && (int) $ticket->team_id === $teamId);
    }

    /**
     * An assignee is an active person of the ticket's team, and the team's kind must agree with the ticket's holding
     * kind (paper 4.6, answer 2). The owner may be put on any ticket. A person who already holds the ticket keeps it
     * only while the team does not change, so editing other fields never silently drops them.
     */
    public function mayAssign(User $actor, User $candidate, int $teamId, ?Ticket $ticket = null): bool
    {
        if ($candidate->role === UserRole::Owner) {
            return $actor->role === UserRole::Owner;
        }

        if (! $candidate->is_active) {
            return false;
        }

        $fits = (int) $candidate->team_id === $teamId;
        $kind = $ticket !== null ? TeamKinds::ofTicket($ticket) : null;

        if ($fits && $kind !== null && TeamKinds::ofUser($candidate) !== $kind) {
            $fits = false;
        }

        if ($fits) {
            return true;
        }

        return $this->alreadyAssigned($candidate, $teamId, $ticket);
    }

    /**
     * A follower is an active account of the actor's team or of the ticket's team. The owner may add anybody. Someone
     * who already follows the ticket stays, whatever team or state they are in now.
     */
    public function mayFollow(User $actor, User $candidate, int $teamId, ?Ticket $ticket = null): bool
    {
        if ($ticket !== null && $ticket->followers()->whereKey($candidate->getKey())->exists()) {
            return true;
        }

        if (! $candidate->is_active) {
            return false;
        }

        if ($actor->role === UserRole::Owner) {
            return true;
        }

        return $candidate->team_id !== null
            && in_array((int) $candidate->team_id, array_filter([(int) $actor->team_id, $teamId]), true);
    }

    /** Current assignees that would no longer fit if the ticket moved to $teamId. @return Collection<int, User> */
    public function misfits(Ticket $ticket, int $teamId): Collection
    {
        return $ticket->assignees()->get()->reject(
            fn (User $u): bool => $u->role === UserRole::Owner || (int) $u->team_id === $teamId,
        )->values();
    }

    private function alreadyAssigned(User $candidate, int $teamId, ?Ticket $ticket): bool
    {
        return $ticket !== null
            && (int) $ticket->team_id === $teamId
            && $ticket->assignees()->whereKey($candidate->getKey())->exists();
    }
}
