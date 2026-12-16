<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may do what with a ticket. There is no Gate::before: admins and project managers pass through
 * canManageProjects(). Scope (T-01/T-02) is Ticket::visibleTo / canBeSeenBy: out of scope = 404 (route binding),
 * in scope but not allowed = 403 (this policy). Members work on tickets they created or are assigned to,
 * clients (stakeholders) only read the tickets they follow and cannot follow, comment or attach anything.
 */
class TicketPolicy
{
    /**
     * Lookups already answered by THIS instance. Gate builds a new policy for every check, so nothing goes stale
     * there; TicketPermissions keeps one instance for one page, which keeps its query count flat.
     *
     * @var array<string, bool>
     */
    private array $memo = [];

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Ticket $ticket): bool
    {
        return $this->canSee($user, $ticket);
    }

    /**
     * The staff side of the ticket page: comments, files, links, people, customer, team, activity, workflow numbers
     * and the resolution notes. A client who follows the ticket reads the allowed fields only (T-02): the page asks
     * this ability instead of looking at a role name.
     */
    public function viewInternal(User $user, Ticket $ticket): bool
    {
        return $user->role->canWork() && $this->canSee($user, $ticket);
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

    /** A client does not follow by themselves: the staff adds them as a follower from the ticket screen (T-04). */
    public function follow(User $user, Ticket $ticket): bool
    {
        return $user->role->canWork() && $this->canSee($user, $ticket);
    }

    public function remind(User $user, Ticket $ticket): bool
    {
        return $user->role->canWork() && $this->canSee($user, $ticket);
    }

    /** Also the check behind deleting a link: a ticket out of scope answers 404 there too (A-2). */
    public function attach(User $user, Ticket $ticket): Response|bool
    {
        if (! $this->inScope($user, $ticket)) {
            return Response::denyAsNotFound();
        }

        return $this->update($user, $ticket);
    }

    public function delete(User $user, Ticket $ticket): bool
    {
        return $user->canManageProjects();
    }

    /** The client share link: admins, project managers (T-03) and the members assigned to the ticket (not the creator). */
    public function share(User $user, Ticket $ticket): bool
    {
        if ($ticket->status->isDraft()) {
            return false;
        }

        return $user->canManageProjects() || ($user->role->canWork() && $this->isAssigned($user, $ticket));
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

    /** Inside the person's scope (Ticket::canBeSeenBy), except a draft: only its creator and the project managers open it. */
    private function canSee(User $user, Ticket $ticket): bool
    {
        if (! $this->inScope($user, $ticket)) {
            return false;
        }

        return ! $ticket->status->isDraft() || $user->canManageProjects() || $ticket->created_by === $user->id;
    }

    private function involved(User $user, Ticket $ticket): bool
    {
        if (! $user->role->canWork()) {
            return false;
        }

        return $ticket->created_by === $user->id || $this->isAssigned($user, $ticket);
    }

    private function inScope(User $user, Ticket $ticket): bool
    {
        return $this->memo['scope:'.spl_object_id($ticket).':'.$user->id] ??= $ticket->canBeSeenBy($user);
    }

    private function isAssigned(User $user, Ticket $ticket): bool
    {
        return $this->memo['assigned:'.spl_object_id($ticket).':'.$user->id] ??= $ticket->assignees()->whereKey($user->id)->exists();
    }
}
