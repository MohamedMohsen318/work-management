<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

class CommentPolicy
{
    /** Authors may delete their own comments; project managers may moderate. */
    public function delete(User $user, Comment $comment): bool
    {
        return $comment->user_id === $user->id || $user->canManageProjects();
    }
}
