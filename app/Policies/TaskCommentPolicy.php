<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may do what with a task comment. There is no visibility ability here: a task comment has no customer thread.
 * Editing is the author's; deleting is the author's, the owner's, or a manager of the task's team.
 */
class TaskCommentPolicy
{
    public function create(User $user, TaskComment $comment): Response|bool
    {
        return $this->inScope($user, $comment) ?? $user->can('comment', $comment->task);
    }

    public function update(User $user, TaskComment $comment): Response|bool
    {
        if (($denied = $this->inScope($user, $comment)) !== null) {
            return $denied;
        }

        return (int) $comment->author_id === (int) $user->getKey();
    }

    public function delete(User $user, TaskComment $comment): Response|bool
    {
        if (($denied = $this->inScope($user, $comment)) !== null) {
            return $denied;
        }

        if ((int) $comment->author_id === (int) $user->getKey()) {
            return true;
        }

        return $user->can('delete', $comment->task);
    }

    private function inScope(User $user, TaskComment $comment): ?Response
    {
        return $comment->task->canBeSeenBy($user) ? null : Response::denyAsNotFound();
    }
}
