<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\NotificationType;
use App\Models\Task;
use App\Models\Ticket;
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

    /**
     * Which of these notifications may still show the item they point at (QA-01).
     *
     * The rule is the model's own canBeSeenBy(), never a copy of it, so the list and the details page
     * cannot disagree. The subjects themselves are loaded in at most two queries; the only per-row cost
     * is the visibility check on the tickets of this page (a page is 15 rows at most).
     *
     * @param  Collection<int, UserNotification>  $notifications
     * @return array<int, bool> notification id => the viewer may see its item
     */
    public function visibility(Collection $notifications, User $viewer): array
    {
        $idsOf = fn (string $type): array => $notifications
            ->filter(fn (UserNotification $n): bool => ($n->data['subject_type'] ?? null) === $type)
            ->map(fn (UserNotification $n): int => (int) ($n->data['subject_id'] ?? 0))
            ->filter()->unique()->values()->all();

        $ticketIds = $idsOf('ticket');
        $taskIds = $idsOf('task');

        $tickets = $ticketIds === [] ? collect() : Ticket::query()->whereKey($ticketIds)->get()->keyBy(fn (Ticket $t): int => (int) $t->getKey());
        $tasks = $taskIds === [] ? collect() : Task::query()->whereKey($taskIds)->get()->keyBy(fn (Task $t): int => (int) $t->getKey());

        $visible = [];

        foreach ($notifications as $notification) {
            $id = (int) ($notification->data['subject_id'] ?? 0);
            $subject = match ($notification->data['subject_type'] ?? null) {
                'ticket' => $tickets->get($id),
                'task' => $tasks->get($id),
                default => null,
            };

            $visible[$notification->getKey()] = $subject === null || $subject->canBeSeenBy($viewer);
        }

        return $visible;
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
