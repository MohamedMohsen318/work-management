<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Attachment;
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
        $subject = $attachment->subject();

        // A row whose parent is gone, or whose comment was deleted, has nothing to show and no page to name.
        if ($subject === null) {
            return Response::denyAsNotFound();
        }

        $comment = $attachment->comment();

        if ($comment !== null && $comment->trashed()) {
            return Response::denyAsNotFound();
        }

        if (! $subject->canBeSeenBy($user)) {
            return Response::denyAsNotFound();
        }

        return $user->can('view', $subject);
    }

    /** The only way bytes leave the disk (paper 3.4, 3.5): the same answer as view, asked by the download route. */
    public function download(User $user, Attachment $attachment): Response|bool
    {
        return $this->view($user, $attachment);
    }

    public function delete(User $user, Attachment $attachment): Response|bool
    {
        $subject = $attachment->subject();

        if ($subject === null) {
            return Response::denyAsNotFound();
        }

        if (! $subject->canBeSeenBy($user)) {
            return Response::denyAsNotFound();
        }

        if ((int) $attachment->user_id === (int) $user->getKey() || $user->role === UserRole::Owner) {
            return true;
        }

        return $this->managesSubject($user, $subject);
    }

    private function managesSubject(User $user, Ticket|Task $subject): bool
    {
        if (! TeamKinds::isManager($user) || $user->team_id === null) {
            return false;
        }

        return (int) $subject->team_id === (int) $user->team_id;
    }
}
