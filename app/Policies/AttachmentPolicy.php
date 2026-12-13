<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Attachment;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AttachmentPolicy
{
    /** A ticket attachment outside the person's scope answers 404: the file must not confirm it exists. */
    public function view(User $user, Attachment $attachment): Response|bool
    {
        $attachable = $attachment->attachable;

        if ($attachable instanceof Ticket && ! ($user->role->canWork() && $attachable->canBeSeenBy($user))) {
            return Response::denyAsNotFound();
        }

        return $user->can('view', $attachable);
    }

    public function delete(User $user, Attachment $attachment): Response|bool
    {
        $attachable = $attachment->attachable;

        if ($attachable instanceof Ticket && ! $attachable->canBeSeenBy($user)) {
            return Response::denyAsNotFound();
        }

        return $attachment->user_id === $user->id || $user->canManageProjects();
    }
}
