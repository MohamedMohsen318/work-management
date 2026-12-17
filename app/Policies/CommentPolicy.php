<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Comment;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TeamKinds;
use Illuminate\Auth\Access\Response;

/**
 * Who may delete a comment (paper 3.2, 3.6 conflict 8): a member deletes their own internal comment, the owner
 * deletes anything, and the operations manager deletes any comment on a ticket their team holds.
 */
class CommentPolicy
{
    public function delete(User $user, Comment $comment): Response|bool
    {
        $commentable = $comment->commentable;

        if ($commentable instanceof Ticket && ! $commentable->canBeSeenBy($user)) {
            return Response::denyAsNotFound();
        }

        if ($comment->user_id === $user->id || $user->role === UserRole::Owner) {
            return true;
        }

        return $user->role === UserRole::OperationsTeamManager
            && $commentable instanceof Ticket
            && $user->team_id !== null
            && (int) $commentable->team_id === (int) $user->team_id
            && TeamKinds::ofUser($user) === TeamKinds::ofTicket($commentable);
    }
}
