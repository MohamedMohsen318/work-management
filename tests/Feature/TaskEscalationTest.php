<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Jobs\EscalateOverdueTasks;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Notifications\WorkItemNotification;
use App\Services\Operations\Work\TaskEscalationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TaskEscalationTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $assignee;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->team = Team::factory()->create();
        $this->assignee = $this->makeUser(null, $this->team);
        $this->manager = $this->makeUser('projectManager', $this->team);
    }

    private function overdueTask(int $days, array $attributes = []): Task
    {
        $task = Task::factory()->create($attributes + [
            'team_id' => $this->team->id,
            'status' => TaskStatus::InProgress,
            'priority' => Priority::Medium,
            'due_date' => now()->subDays($days)->toDateString(),
        ]);
        $task->assignees()->attach($this->assignee);

        return $task;
    }

    private function escalate(): array
    {
        return app(TaskEscalationService::class)->run();
    }

    public function test_one_day_overdue_warns_the_assignee_but_keeps_the_priority(): void
    {
        $task = $this->overdueTask(1);

        $this->assertSame(['escalated' => 1, 'raised' => 0, 'reset' => 0], $this->escalate());

        $task->refresh();
        $this->assertSame(1, (int) $task->escalation_level);
        $this->assertSame(Priority::Medium, $task->priority);
        Notification::assertSentTo($this->assignee, WorkItemNotification::class);
        Notification::assertNotSentTo($this->manager, WorkItemNotification::class);
    }

    public function test_three_days_overdue_raises_the_priority_one_step_and_tells_the_managers(): void
    {
        $task = $this->overdueTask(3);

        $this->assertSame(['escalated' => 1, 'raised' => 1, 'reset' => 0], $this->escalate());

        $task->refresh();
        $this->assertSame(2, (int) $task->escalation_level);
        $this->assertSame(Priority::High, $task->priority);
        Notification::assertSentTo($this->assignee, WorkItemNotification::class);
        Notification::assertSentTo($this->manager, WorkItemNotification::class);
        $this->assertDatabaseHas('task_activities', ['task_id' => $task->id, 'action' => 'priority_changed', 'actor_id' => null]);
    }

    public function test_running_twice_changes_nothing_the_second_time(): void
    {
        $task = $this->overdueTask(5);

        $this->escalate();
        $this->assertSame(['escalated' => 0, 'raised' => 0, 'reset' => 0], $this->escalate());

        $this->assertSame(Priority::High, $task->fresh()->priority);
        Notification::assertSentToTimes($this->assignee, WorkItemNotification::class, 1);
    }

    public function test_a_task_goes_through_level_one_and_then_level_two_as_days_pass(): void
    {
        $task = $this->overdueTask(1);
        $this->escalate();

        $task->update(['due_date' => now()->subDays(4)->toDateString()]);
        $this->assertSame(['escalated' => 1, 'raised' => 1, 'reset' => 0], $this->escalate());

        $this->assertSame(2, (int) $task->fresh()->escalation_level);
        Notification::assertSentToTimes($this->assignee, WorkItemNotification::class, 2);
    }

    public function test_the_priority_never_goes_above_critical(): void
    {
        $task = $this->overdueTask(4, ['priority' => Priority::Critical]);

        $this->escalate();

        $this->assertSame(Priority::Critical, $task->fresh()->priority);
        $this->assertDatabaseMissing('task_activities', ['task_id' => $task->id, 'action' => 'priority_changed']);
    }

    public function test_drafts_finished_and_undated_tasks_and_future_tasks_are_ignored(): void
    {
        $this->overdueTask(5, ['status' => TaskStatus::Draft]);
        $this->overdueTask(5, ['status' => TaskStatus::Completed]);
        $this->overdueTask(5, ['status' => TaskStatus::Cancelled]);
        $this->overdueTask(5, ['due_date' => null]);
        $this->overdueTask(0);

        $this->assertSame(['escalated' => 0, 'raised' => 0, 'reset' => 0], $this->escalate());
        Notification::assertNothingSent();
    }

    public function test_a_task_that_is_no_longer_overdue_goes_back_to_level_zero_and_can_escalate_again(): void
    {
        $task = $this->overdueTask(3);
        $this->escalate();

        $task->update(['due_date' => now()->addDays(5)->toDateString()]);
        $this->assertSame(['escalated' => 0, 'raised' => 0, 'reset' => 1], $this->escalate());
        $this->assertSame(0, (int) $task->fresh()->escalation_level);

        $task->update(['due_date' => now()->subDays(1)->toDateString()]);
        $this->assertSame(1, $this->escalate()['escalated']);
    }

    public function test_a_finished_task_is_reset_so_a_reopened_one_starts_clean(): void
    {
        $task = $this->overdueTask(3);
        $this->escalate();

        $task->update(['status' => TaskStatus::Completed]);

        $this->assertSame(1, $this->escalate()['reset']);
        $this->assertSame(0, (int) $task->fresh()->escalation_level);
    }

    public function test_the_job_runs_the_service(): void
    {
        $task = $this->overdueTask(2);

        (new EscalateOverdueTasks)->handle(app(TaskEscalationService::class));

        $this->assertSame(1, (int) $task->fresh()->escalation_level);
    }

    public function test_the_job_is_scheduled_hourly(): void
    {
        // Found by its cron expression; the job class is proven by running the event and seeing what it queues.
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($e): bool => $e->expression === '0 * * * *');

        $this->assertCount(1, $events);

        Queue::fake();
        $events->first()->run(app());

        Queue::assertPushed(EscalateOverdueTasks::class, 1);
    }

    public function test_level_two_warns_the_managers_of_the_team_but_not_a_plain_member_or_an_inactive_manager(): void
    {
        $member = $this->makeUser(null, $this->team);
        $inactiveManager = $this->makeUser('projectManager', $this->team, ['is_active' => false]);
        $otherTeamManager = $this->makeUser('projectManager');
        $this->overdueTask(3);

        $this->escalate();

        Notification::assertSentTo($this->manager, WorkItemNotification::class);
        Notification::assertNotSentTo($member, WorkItemNotification::class);
        Notification::assertNotSentTo($inactiveManager, WorkItemNotification::class);
        Notification::assertNotSentTo($otherTeamManager, WorkItemNotification::class);
    }

    public function test_the_escalation_notifications_exist_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            foreach ([1, 2] as $level) {
                $this->assertTrue(app('translator')->has("task_escalation.level_$level.title", $locale, false));
                $this->assertTrue(app('translator')->has("task_escalation.level_$level.body", $locale, false));
            }
        }
    }
}
