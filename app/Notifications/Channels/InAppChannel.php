<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\WorkItemNotification;

final class InAppChannel
{
    public function send(User $notifiable, WorkItemNotification $notification): void
    {
        $payload = $notification->toInApp($notifiable);

        $notifiable->inAppNotifications()->create($payload);
    }
}
