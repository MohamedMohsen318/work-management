<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Comment;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CommentPolicy
{
    /** Authors may delete their own comments; project managers may moderate. Out of the ticket's scope is a 404. */
    public function delete(User $user, Comment $comment): Response|bool
    {
        $commentable = $comment->commentable;

        if ($commentable instanceof Ticket && ! $commentable->canBeSeenBy($user)) {
            return Response::denyAsNotFound();
        }

        return $comment->user_id === $user->id || $user->canManageProjects();
    }
}
