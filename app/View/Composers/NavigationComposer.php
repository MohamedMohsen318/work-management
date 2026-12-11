<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Services\NotificationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Feeds the bell dropdown in the top bar of the main layout. */
final class NavigationComposer
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function compose(View $view): void
    {
        $user = Auth::user();

        $view->with([
            'unreadCount' => $user ? $this->notifications->unreadCount($user) : 0,
            'latestNotifications' => $user ? $this->notifications->latest($user, 5) : collect(),
            'totalNotifications' => $user ? $user->inAppNotifications()->count() : 0,
        ]);
    }
}
