<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\UserNotification;

class UserNotificationPolicy
{
    /** Notifications are strictly private – not even admins read someone else's. */
    public function view(User $user, UserNotification $notification): bool
    {
        return $notification->user_id === $user->id;
    }

    public function update(User $user, UserNotification $notification): bool
    {
        return $this->view($user, $notification);
    }
}
