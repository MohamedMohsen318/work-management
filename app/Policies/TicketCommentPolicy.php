<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\Teams\TeamKinds;
use Illuminate\Auth\Access\Response;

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

    private function inScope(User $user, TicketComment $comment): ?Response
    {
        return $comment->ticket->canBeSeenBy($user) ? null : Response::denyAsNotFound();
    }

    private function isAuthor(User $user, TicketComment $comment): bool
    {
        return (int) $comment->author_id === (int) $user->getKey();
    }
}
