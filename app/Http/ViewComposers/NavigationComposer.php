<?php

declare(strict_types=1);

namespace App\Http\ViewComposers;

use App\Services\NotificationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class NavigationComposer
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function compose(View $view): void
    {
        $user = Auth::user();
        $latest = $user ? $this->notifications->latest($user, 5) : collect();

        if ($user) {
            $visible = $this->notifications->visibility($latest, $user);

            foreach ($latest as $notification) {
                if ($visible[$notification->getKey()] ?? true) {
                    continue;
                }

                $notification->title = __('ui.notifications.item_gone');
                $notification->body = '';
                $notification->data = array_merge((array) ($notification->data ?? []), ['reference' => null, 'ref_title' => '']);
            }
        }

        $view->with([
            'unreadCount' => $user ? $this->notifications->unreadCount($user) : 0,
            'latestNotifications' => $latest,
            'totalNotifications' => $user ? $user->inAppNotifications()->count() : 0,
        ]);
    }
}
