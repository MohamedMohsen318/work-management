<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TeamKinds;
use Illuminate\Auth\Access\Response;

/**
 * An attachment is a row whose access is decided every time somebody asks for the bytes (paper 3.4). A file outside
 * the person's scope answers 404, so the file never confirms that it exists.
 */
class AttachmentPolicy
{
    public function view(User $user, Attachment $attachment): Response|bool
    {
        $attachable = $attachment->attachable;

        if ($attachable instanceof Ticket && ! $attachable->canBeSeenBy($user)) {
            return Response::denyAsNotFound();
        }

        return $user->can('view', $attachable);
    }

    /** The only way bytes leave the disk (paper 3.4, 3.5): the same answer as view, asked by the download route. */
    public function download(User $user, Attachment $attachment): Response|bool
    {
        return $this->view($user, $attachment);
    }

    public function delete(User $user, Attachment $attachment): Response|bool
    {
        $attachable = $attachment->attachable;

        if ($attachable instanceof Ticket && ! $attachable->canBeSeenBy($user)) {
            return Response::denyAsNotFound();
        }

        if ($attachment->user_id === $user->id || $user->role === UserRole::Owner) {
            return true;
        }

        return $this->managesSubject($user, $attachable);
    }

    private function managesSubject(User $user, mixed $attachable): bool
    {
        if (! TeamKinds::isManager($user) || $user->team_id === null) {
            return false;
        }

        return match (true) {
            $attachable instanceof Ticket => (int) $attachable->team_id === (int) $user->team_id,
            $attachable instanceof Task => (int) $attachable->team_id === (int) $user->team_id,
            $attachable instanceof Comment => $this->managesSubject($user, $attachable->commentable),
            default => false,
        };
    }
}
