<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\ReminderCreated;
use App\Events\SprintCompleted;
use App\Events\UserAssigned;
use App\Events\UserMentioned;
use App\Events\WorkItemPriorityChanged;
use App\Events\WorkItemStatusChanged;
use App\Listeners\SendWorkItemNotifications;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Explicit listener map (auto-discovery is off in bootstrap/app.php). */
class NotificationEventServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $map = [
            UserAssigned::class => 'handleUserAssigned',
            UserMentioned::class => 'handleUserMentioned',
            WorkItemStatusChanged::class => 'handleStatusChanged',
            WorkItemPriorityChanged::class => 'handlePriorityChanged',
            ReminderCreated::class => 'handleReminderCreated',
            SprintCompleted::class => 'handleSprintCompleted',
        ];

        foreach ($map as $event => $method) {
            Event::listen($event, [SendWorkItemNotifications::class, $method]);
        }
    }
}
