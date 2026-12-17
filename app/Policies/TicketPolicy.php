<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TaskTeamGuard;
use App\Support\TeamKinds;
use Illuminate\Auth\Access\Response;

/**
 * Who may do what with a ticket. There is no Gate::before: every answer is one row of paper 3.2, written once here and
 * asked by the Blade views through @can.
 *
 * Two things this policy deliberately does not do. It does not know the transition table: may-this-role-change-status
 * at all is one question (changeStatus), and which move is legal is TicketStatus and TicketWorkflowService. And it
 * does not decide scope: Ticket::visibleTo / canBeSeenBy answers that, out of scope is a 404 from route binding, and
 * in scope but not allowed is a 403 from here.
 *
 * The one widening is paper 4.7: a team that still holds an open task on a ticket it handed over keeps read access to
 * it, and nothing else. Every ability below that changes something asks holdsOpenTaskOn() and refuses.
 */
class TicketPolicy
{
    public function __construct(private readonly TaskTeamGuard $guard) {}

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
     * The staff side of the ticket page: comments, files, links, people, company, team, activity, workflow numbers and
     * the resolution notes. Every role is staff now, so this is the scope answer; it stays a separate ability because
     * the page asks it and because the stranded window is read-only.
     */
    public function viewInternal(User $user, Ticket $ticket): bool
    {
        return $this->canSee($user, $ticket);
    }

    /** Intake is an operations function: the owner and both operations roles create a ticket, technical does not. */
    public function create(User $user): bool
    {
        return in_array($user->role, [
            UserRole::Owner, UserRole::OperationsTeamManager, UserRole::OperationsTeamMember,
        ], true);
    }

    public function update(User $user, Ticket $ticket): bool
    {
        if ($this->stranded($user, $ticket)) {
            return false;
        }

        if ($ticket->status->isDraft()) { // a draft belongs to its creator; the owner sees everything
            return $user->role === UserRole::Owner || $ticket->isDraftOf($user);
        }

        if ($user->role === UserRole::Owner) {
            return true;
        }

        if (TeamKinds::isManager($user)) {
            return $this->managesHoldingTeam($user, $ticket);
        }

        return $this->isAssigned($user, $ticket);
    }

    /**
     * May this role change a status at all? The move itself is the transition table's business (paper 4.3): the owner,
     * and the manager whose team kind matches the team that holds the ticket.
     */
    public function changeStatus(User $user, Ticket $ticket): bool
    {
        if ($this->stranded($user, $ticket)) {
            return false;
        }

        if ($user->role === UserRole::Owner) {
            return true;
        }

        return $this->managesHoldingTeam($user, $ticket);
    }

    /** The name paper 4.3 gives this question; changeStatus is the name every existing caller uses. */
    public function updateStatus(User $user, Ticket $ticket): bool
    {
        return $this->changeStatus($user, $ticket);
    }

    /**
     * Closing is any move into resolved or archived (paper 4.8.6). This ability answers who may attempt it; the
     * open-task rule and the reason requirement are TicketClosureGuard's, called by the workflow service alone.
     */
    public function close(User $user, Ticket $ticket): bool
    {
        if ($ticket->status->isClosed() || $ticket->status->isDraft() || $this->stranded($user, $ticket)) {
            return false;
        }

        return $user->role === UserRole::Owner || $this->managesHoldingTeam($user, $ticket);
    }

    /** Resolve follows the holding team: the manager of the team that owns the ticket now (paper 3.2, 4.6). */
    public function resolve(User $user, Ticket $ticket): bool
    {
        if ($ticket->status->isDraft() || $ticket->status->isArchived() || $this->stranded($user, $ticket)) {
            return false;
        }

        return $user->role === UserRole::Owner || $this->managesHoldingTeam($user, $ticket);
    }

    public function comment(User $user, Ticket $ticket): bool
    {
        return $this->canSee($user, $ticket);
    }

    public function follow(User $user, Ticket $ticket): bool
    {
        return $this->canSee($user, $ticket);
    }

    public function remind(User $user, Ticket $ticket): bool
    {
        return $this->canSee($user, $ticket);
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
        return $user->role === UserRole::Owner;
    }

    /**
     * The customer share link, one ability for create, rotate and revoke (paper 3.6, conflict 4): the owner, the
     * operations manager of the team that holds the ticket, and an operations member assigned to it.
     */
    public function share(User $user, Ticket $ticket): bool
    {
        return $this->manageShare($user, $ticket);
    }

    /** The same rule under the name the revoke form uses: stopping a link is the ability that started it (3.2). */
    public function unshare(User $user, Ticket $ticket): bool
    {
        return $this->manageShare($user, $ticket);
    }

    /** Q-14b: a link with no end date is the owner's decision alone; everyone else gets the 90-day default. */
    public function shareWithoutExpiry(User $user, Ticket $ticket): bool
    {
        return $user->role === UserRole::Owner && $this->manageShare($user, $ticket);
    }

    public function manageShare(User $user, Ticket $ticket): bool
    {
        if ($ticket->status->isDraft() || $this->stranded($user, $ticket)) {
            return false;
        }

        if ($user->role === UserRole::Owner) {
            return true;
        }

        if ($user->role === UserRole::OperationsTeamManager) {
            return $this->managesHoldingTeam($user, $ticket);
        }

        return $user->role === UserRole::OperationsTeamMember && $this->isAssigned($user, $ticket);
    }

    public function publish(User $user, Ticket $ticket): bool
    {
        return $ticket->status->isDraft() && $this->update($user, $ticket);
    }

    public function archive(User $user, Ticket $ticket): bool
    {
        if ($ticket->status !== TicketStatus::Resolved) {
            return false;
        }

        return $user->role === UserRole::Owner || $this->managesTeam($user, $ticket);
    }

    public function unarchive(User $user, Ticket $ticket): bool
    {
        if (! $ticket->status->isArchived()) {
            return false;
        }

        return $user->role === UserRole::Owner || $this->managesTeam($user, $ticket);
    }

    /** Who may be put on the ticket: the owner, and a manager inside their own team (paper 3.2, 4.6). */
    public function assign(User $user, Ticket $ticket): bool
    {
        if ($this->stranded($user, $ticket)) {
            return false;
        }

        return $user->role === UserRole::Owner || ($this->managesTeam($user, $ticket) && $this->managesHoldingTeam($user, $ticket));
    }

    /** Choosing the receiving team on a handoff: the owner and both managers (paper 3.2). */
    public function chooseTeam(User $user, Ticket $ticket): bool
    {
        return $user->role === UserRole::Owner || TeamKinds::isManager($user);
    }

    /** Linking a task to the ticket is editing the task's ticket: the owner and the manager of the ticket's team. */
    public function linkTask(User $user, Ticket $ticket): bool
    {
        return $user->role === UserRole::Owner || $this->managesHoldingTeam($user, $ticket);
    }

    public function linkCluster(User $user, Ticket $ticket): bool
    {
        return $user->role === UserRole::Owner || TeamKinds::isManager($user);
    }

    /** The stranded window of 4.7, asked as its own question so the show page can label the page read-only. */
    public function viewStranded(User $user, Ticket $ticket): bool
    {
        return $this->stranded($user, $ticket);
    }

    /** Inside the person's scope, the stranded window included; a draft is its creator's and the owner's alone. */
    private function canSee(User $user, Ticket $ticket): bool
    {
        if (! $this->inScope($user, $ticket) && ! $this->stranded($user, $ticket)) {
            return false;
        }

        return ! $ticket->status->isDraft() || $user->role === UserRole::Owner || $ticket->isDraftOf($user);
    }

    /** The team that holds the ticket now is the person's team, and the person manages that kind of team. */
    private function managesHoldingTeam(User $user, Ticket $ticket): bool
    {
        return TeamKinds::isManager($user)
            && $user->team_id !== null
            && (int) $ticket->team_id === (int) $user->team_id
            && TeamKinds::ofUser($user) === TeamKinds::ofTicket($ticket);
    }

    /** The person manages the team the ticket sits in, whatever its kind (resolved and archived tickets). */
    private function managesTeam(User $user, Ticket $ticket): bool
    {
        return TeamKinds::isManager($user)
            && $user->team_id !== null
            && (int) $ticket->team_id === (int) $user->team_id;
    }

    /** Read-only access a team keeps while it still holds an open task on a ticket the other team owns (4.7). */
    private function stranded(User $user, Ticket $ticket): bool
    {
        return $this->memo['stranded:'.spl_object_id($ticket).':'.$user->id] ??= $this->guard->holdsOpenTaskOn($ticket, $user);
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
