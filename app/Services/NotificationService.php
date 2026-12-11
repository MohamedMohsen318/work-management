<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\NotificationType;
use App\Models\User;
use App\Models\UserNotification;
use App\Notifications\WorkItemNotification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

class NotificationService
{
    /**
     * Deliver one notification to every active, distinct recipient.
     *
     * @param  iterable<User>  $recipients
     */
    public function notify(iterable $recipients, WorkItemNotification $notification): void
    {
        $users = collect($recipients)->filter(fn (User $u): bool => $u->is_active)->unique('id')->values();

        if ($users->isNotEmpty()) {
            Notification::send($users, $notification);
        }
    }

    public function unreadCount(User $user): int
    {
        return $user->inAppNotifications()->unread()->count();
    }

    /** @return Collection<int, UserNotification> */
    public function latest(User $user, int $limit = 5): Collection
    {
        return $user->inAppNotifications()->latest()->latest('id')->limit($limit)->get();
    }

    /** @return LengthAwarePaginator<UserNotification> */
    public function paginate(User $user, ?string $read = null, ?NotificationType $type = null, int $perPage = 15): LengthAwarePaginator
    {
        return $user->inAppNotifications()
            ->when($read === 'unread', fn ($q) => $q->unread())
            ->when($read === 'read', fn ($q) => $q->whereNotNull('read_at'))
            ->when($type, fn ($q, NotificationType $t) => $q->where('type', $t->value))
            ->latest()->latest('id')
            ->paginate($perPage)->withQueryString();
    }

    public function markRead(UserNotification $notification): void
    {
        if ($notification->isUnread()) {
            $notification->forceFill(['read_at' => now()])->save();
        }
    }

    public function markAllRead(User $user): int
    {
        return $user->inAppNotifications()->unread()->update(['read_at' => now()]);
    }

    /** Housekeeping: delete notifications that were read more than $days days ago. */
    public function pruneRead(int $days = 60): int
    {
        return UserNotification::query()->whereNotNull('read_at')->where('read_at', '<', now()->subDays($days))->delete();
    }
}
