<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

/**
 * Admin passes everything (Gate::before). Project managers manage all tickets, team members work on tickets
 * they created or are assigned to, stakeholders are read-only.
 */
class TicketPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Ticket $ticket): bool
    {
        return $this->canSee($user, $ticket);
    }

    public function create(User $user): bool
    {
        return $user->role->canWork();
    }

    public function update(User $user, Ticket $ticket): bool
    {
        if ($ticket->status->isDraft()) { // a draft belongs to its creator until it is published
            return $user->canManageProjects() || ($user->role->canWork() && $ticket->created_by === $user->id);
        }

        return $user->canManageProjects() || $this->involved($user, $ticket);
    }

    public function changeStatus(User $user, Ticket $ticket): bool
    {
        return $this->update($user, $ticket);
    }

    public function resolve(User $user, Ticket $ticket): bool
    {
        return ! in_array($ticket->status, [TicketStatus::Draft, TicketStatus::Archived], true) && $this->update($user, $ticket);
    }

    public function comment(User $user, Ticket $ticket): bool
    {
        return $user->role->canWork() && $this->canSee($user, $ticket);
    }

    public function follow(User $user, Ticket $ticket): bool
    {
        return $this->canSee($user, $ticket);
    }

    public function remind(User $user, Ticket $ticket): bool
    {
        return $user->role->canWork() && $this->canSee($user, $ticket);
    }

    public function attach(User $user, Ticket $ticket): bool
    {
        return $this->update($user, $ticket);
    }

    public function delete(User $user, Ticket $ticket): bool
    {
        return $user->canManageProjects();
    }

    /** The client share link: admins and the people assigned to the ticket (not the creator, not other managers). */
    public function share(User $user, Ticket $ticket): bool
    {
        return ! $ticket->status->isDraft() && ($user->isAdmin() || $ticket->assignees()->whereKey($user->id)->exists());
    }

    public function publish(User $user, Ticket $ticket): bool
    {
        return $ticket->status->isDraft() && $this->update($user, $ticket);
    }

    public function archive(User $user, Ticket $ticket): bool
    {
        return $ticket->status === TicketStatus::Resolved && $this->update($user, $ticket);
    }

    public function unarchive(User $user, Ticket $ticket): bool
    {
        return $ticket->status->isArchived() && $this->update($user, $ticket);
    }

    /** Every ticket is visible to everybody except a draft: only its creator and the project managers can open it. */
    private function canSee(User $user, Ticket $ticket): bool
    {
        return ! $ticket->status->isDraft() || $user->canManageProjects() || $ticket->created_by === $user->id;
    }

    private function involved(User $user, Ticket $ticket): bool
    {
        if (! $user->role->canWork()) {
            return false;
        }

        return $ticket->created_by === $user->id || $ticket->assignees()->whereKey($user->id)->exists();
    }
}
