<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Operations\Work\TaskTeamGuard;
use App\Services\Teams\TeamKinds;
use Illuminate\Auth\Access\Response;

/**
 * Who may do what with a ticket. There is no Gate::before: every answer is one row, written once here and
 * asked by the Blade views through @can.
 *
 * Two things this policy deliberately does not do. It does not know the transition table: may-this-role-change-status
 * at all is one question (changeStatus), and which move is legal is TicketStatus and TicketWorkflowService. And it
 * does not decide scope: Ticket::visibleTo / canBeSeenBy answers that, out of scope is a 404 from route binding, and
 * in scope but not allowed is a 403 from here.
 *
 * The one widening: a team that still holds an open task on a ticket it handed over keeps read access to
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

    public function viewInternal(User $user, Ticket $ticket): bool
    {
        return $this->canSee($user, $ticket);
    }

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

        if ($ticket->status->isDraft()) {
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

    public function updateStatus(User $user, Ticket $ticket): bool
    {
        return $this->changeStatus($user, $ticket);
    }

    public function close(User $user, Ticket $ticket): bool
    {
        if ($ticket->status->isClosed() || $ticket->status->isDraft() || $this->stranded($user, $ticket)) {
            return false;
        }

        return $user->role === UserRole::Owner || $this->managesHoldingTeam($user, $ticket);
    }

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

    public function share(User $user, Ticket $ticket): bool
    {
        return $this->manageShare($user, $ticket);
    }

    public function unshare(User $user, Ticket $ticket): bool
    {
        return $this->manageShare($user, $ticket);
    }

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

    public function assign(User $user, Ticket $ticket): bool
    {
        if ($this->stranded($user, $ticket)) {
            return false;
        }

        return $user->role === UserRole::Owner || ($this->managesTeam($user, $ticket) && $this->managesHoldingTeam($user, $ticket));
    }

    public function chooseTeam(User $user, Ticket $ticket): bool
    {
        return $user->role === UserRole::Owner || TeamKinds::isManager($user);
    }

    public function linkTask(User $user, Ticket $ticket): bool
    {
        return $user->role === UserRole::Owner || $this->managesHoldingTeam($user, $ticket);
    }

    public function linkCluster(User $user, Ticket $ticket): bool
    {
        return $user->role === UserRole::Owner || TeamKinds::isManager($user);
    }

    public function viewStranded(User $user, Ticket $ticket): bool
    {
        return $this->stranded($user, $ticket);
    }

    private function canSee(User $user, Ticket $ticket): bool
    {
        if (! $this->inScope($user, $ticket) && ! $this->stranded($user, $ticket)) {
            return false;
        }

        return ! $ticket->status->isDraft() || $user->role === UserRole::Owner || $ticket->isDraftOf($user);
    }

    private function managesHoldingTeam(User $user, Ticket $ticket): bool
    {
        return TeamKinds::isManager($user)
            && $user->team_id !== null
            && (int) $ticket->team_id === (int) $user->team_id
            && TeamKinds::ofUser($user) === TeamKinds::ofTicket($ticket);
    }

    private function managesTeam(User $user, Ticket $ticket): bool
    {
        return TeamKinds::isManager($user)
            && $user->team_id !== null
            && (int) $ticket->team_id === (int) $user->team_id;
    }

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
