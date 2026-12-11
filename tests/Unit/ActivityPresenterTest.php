<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ActivityEvent;
use App\Models\ActivityLog;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Support\ActivityPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

class ActivityPresenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_changes_read_naturally_in_both_languages(): void
    {
        $user = User::factory()->create(['name' => 'Ahmed']);
        $ticket = Ticket::factory()->create();
        $log = app(ActivityLogService::class)->log($ticket, ActivityEvent::StatusChanged, ['from' => 'open', 'to' => 'in_progress'], causer: $user);

        App::setLocale('en');
        $this->assertSame('Ahmed changed the status from Open to In Progress', ActivityPresenter::describe($log->load('causer')));

        App::setLocale('ar');
        $this->assertSame('غيّر Ahmed الحالة من مفتوحة إلى قيد التنفيذ', ActivityPresenter::describe($log));
    }

    public function test_task_statuses_are_translated_with_the_task_enum(): void
    {
        $task = Task::factory()->create();
        $log = app(ActivityLogService::class)->log($task, ActivityEvent::StatusChanged, ['from' => 'to_do', 'to' => 'blocked']);

        App::setLocale('en');
        $this->assertStringContainsString('from To Do to Blocked', ActivityPresenter::describe($log));
    }

    public function test_every_activity_event_has_a_sentence_in_both_languages(): void
    {
        $log = new ActivityLog(['subject_type' => 'ticket', 'properties' => ['name' => 'x']]);

        foreach (['en', 'ar'] as $locale) {
            App::setLocale($locale);

            foreach (ActivityEvent::cases() as $event) {
                $log->event = $event;
                $this->assertStringNotContainsString('activity.', ActivityPresenter::describe($log), "[$locale] no sentence for {$event->value}");
            }
        }
    }

    public function test_system_actions_without_a_causer_are_attributed_to_the_system(): void
    {
        $log = app(ActivityLogService::class)->log(Ticket::factory()->create(), ActivityEvent::Deleted);

        App::setLocale('en');
        $this->assertSame('System deleted this item', ActivityPresenter::describe($log));
    }
}
