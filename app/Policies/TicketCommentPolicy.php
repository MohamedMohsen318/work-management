<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\TicketComment;
use App\Models\User;
use App\Support\TeamKinds;
use Illuminate\Auth\Access\Response;

/**
 * Who may do what with a ticket comment (paper 2.7.1, 2.7.2). Reading the page is TicketPolicy::viewInternal's answer;
 * this class answers only the acts:
 *
 *  - write: whoever may comment on the ticket (TicketPolicy::comment);
 *  - edit: the author, and nobody else, because the words are the author's;
 *  - change visibility: the owner and the operations manager of the team that holds the ticket. Never the author
 *    alone: moving a note into the customer thread is a decision about the customer, not an edit;
 *  - delete: the author, the owner, or the operations manager of the holding team.
 */
class TicketCommentPolicy
{
    public function create(User $user, TicketComment $comment): Response|bool
    {
        return $this->inScope($user, $comment) ?? $user->can('comment', $comment->ticket);
    }

    public function update(User $user, TicketComment $comment): Response|bool
    {
        if (($denied = $this->inScope($user, $comment)) !== null) {
            return $denied;
        }

        return $this->isAuthor($user, $comment);
    }

    public function changeVisibility(User $user, TicketComment $comment): Response|bool
    {
        if (($denied = $this->inScope($user, $comment)) !== null) {
            return $denied;
        }

        if ($user->role === UserRole::Owner) {
            return true;
        }

        $ticket = $comment->ticket;

        return $user->role === UserRole::OperationsTeamManager
            && $user->team_id !== null
            && (int) $ticket->team_id === (int) $user->team_id
            && TeamKinds::ofUser($user) === TeamKinds::ofTicket($ticket);
    }

    public function delete(User $user, TicketComment $comment): Response|bool
    {
        if (($denied = $this->inScope($user, $comment)) !== null) {
            return $denied;
        }

        if ($this->isAuthor($user, $comment) || $user->role === UserRole::Owner) {
            return true;
        }

        $ticket = $comment->ticket;

        return $user->role === UserRole::OperationsTeamManager
            && $user->team_id !== null
            && (int) $ticket->team_id === (int) $user->team_id
            && TeamKinds::ofUser($user) === TeamKinds::ofTicket($ticket);
    }

    /** A comment on a ticket the person cannot see is a 404, not a 403: the page does not exist for them. */
    private function inScope(User $user, TicketComment $comment): ?Response
    {
        return $comment->ticket->canBeSeenBy($user) ? null : Response::denyAsNotFound();
    }

    private function isAuthor(User $user, TicketComment $comment): bool
    {
        return (int) $comment->author_id === (int) $user->getKey();
    }
}
