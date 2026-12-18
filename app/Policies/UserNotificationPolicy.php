<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\UserNotification;

class UserNotificationPolicy
{
    public function view(User $user, UserNotification $notification): bool
    {
        return $notification->user_id === $user->id;
    }

    public function update(User $user, UserNotification $notification): bool
    {
        return $this->view($user, $notification);
    }
}
