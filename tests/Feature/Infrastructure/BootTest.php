<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\Events\ReminderCreated;
use App\Events\SprintCompleted;
use App\Events\UserAssigned;
use App\Events\UserMentioned;
use App\Events\WorkItemPriorityChanged;
use App\Events\WorkItemStatusChanged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** What the application registers on boot, with no help from any test. */
class BootTest extends TestCase
{
    public function test_the_area_routes_are_registered_behind_auth(): void
    {
        foreach ([
            'tickets.workload', 'tasks.workload', 'tasks.stalled.index',
            'components.index', 'admin.clients.create', 'reports.tickets.export.file',
        ] as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, $name.' is not registered');
            $this->assertContains('web', $route->gatherMiddleware(), $name);
            $this->assertContains('auth', $route->gatherMiddleware(), $name);
        }
    }

    public function test_each_notification_event_has_exactly_one_listener(): void
    {
        foreach ([
            UserAssigned::class, UserMentioned::class, WorkItemStatusChanged::class,
            WorkItemPriorityChanged::class, ReminderCreated::class, SprintCompleted::class,
        ] as $event) {
            $this->assertCount(1, Event::getRawListeners()[$event] ?? [], $event);
        }
    }
}
