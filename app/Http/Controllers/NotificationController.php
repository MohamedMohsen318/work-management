<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\NotificationType;
use App\Http\Requests\NotificationFilterRequest;
use App\Models\ActivityLog;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\UserNotification;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(NotificationFilterRequest $request): View
    {
        $user = $request->user();
        $filters = $request->filters();
        $notifications = $this->notifications->paginate($user, $filters['read'] ?? null, NotificationType::tryFrom($filters['type'] ?? ''), 15);

        return view('notifications.index', [
            'notifications' => $notifications,
            'filters' => $filters,
            'types' => NotificationType::cases(),
            'counts' => ['all' => $user->inAppNotifications()->count(), 'unread' => $this->notifications->unreadCount($user)],
            // QA-01: a notification may point at an item the recipient has since lost access to.
            'visible' => $this->notifications->visibility($notifications->getCollection(), $user),
        ]);
    }

    /** Details page: marks the notification as read and shows the related item with the latest activity around it. */
    public function show(UserNotification $notification): View
    {
        $this->authorize('view', $notification);
        $this->notifications->markRead($notification);

        $data = $notification->data ?? [];
        $subject = match ($data['subject_type'] ?? null) {
            'ticket' => Ticket::query()->with(['team', 'assignees', 'followers'])->find($data['subject_id'] ?? 0),
            'task' => Task::query()->with(['team', 'assignees', 'sprint'])->find($data['subject_id'] ?? 0),
            default => null,
        };

        // QA-01: the notification is the recipient's, but the item it points at is not automatically theirs.
        // A reminder or a mention can name anyone, so the item is shown only while its own rule allows it.
        $visible = $subject === null || $subject->canBeSeenBy($notification->user);

        return view('notifications.show', [
            'notification' => $notification,
            'visible' => $visible,
            'subject' => $visible ? $subject : null,
            'timeline' => $visible && $subject !== null
                ? ActivityLog::query()->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->with('causer')->latest('created_at')->latest('id')->limit(6)->get()
                : collect(),
        ]);
    }

    public function read(UserNotification $notification): RedirectResponse
    {
        $this->authorize('update', $notification);
        $this->notifications->markRead($notification);

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->notifications->markAllRead($request->user());

        return back()->with('success', __('ui.flash.all_read'));
    }
}
