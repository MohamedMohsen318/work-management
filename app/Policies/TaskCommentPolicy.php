<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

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
