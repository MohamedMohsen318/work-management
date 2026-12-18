<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Teams\TeamKinds;
use Illuminate\Support\Collection;

class TicketScope
{
    public function mayUseTeam(User $actor, int $teamId, ?Ticket $ticket = null): bool
    {
        if ($actor->role === UserRole::Owner) {
            return true;
        }

        return ($actor->team_id !== null && (int) $actor->team_id === $teamId)
            || ($ticket !== null && (int) $ticket->team_id === $teamId);
    }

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
