<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\Team;
use App\Services\Operations\Work\TaskService;
use App\Services\Rules\InvalidStatusTransitionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DraftTaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_task_can_be_saved_as_a_draft_with_points(): void
    {
        $team = Team::factory()->create();
        $this->signIn('projectManager', team: $team);

        $this->post(route('tasks.store'), ['title' => 'Maybe later', 'priority' => 'low', 'team_id' => $team->id, 'is_draft' => '1', 'points' => '5'])
            ->assertSessionHasNoErrors();

        $task = Task::query()->firstOrFail();
        $this->assertSame(TaskStatus::Draft, $task->status);
        $this->assertSame(5, $task->points);
    }

    public function test_without_the_draft_box_a_task_starts_as_to_do_with_one_point(): void
    {
        $team = Team::factory()->create();
        $this->signIn('projectManager', team: $team);

        $this->post(route('tasks.store'), ['title' => 'Real work', 'priority' => 'low', 'team_id' => $team->id, 'points' => ''])
            ->assertSessionHasNoErrors();

        $task = Task::query()->firstOrFail();
        $this->assertSame(TaskStatus::ToDo, $task->status);
        $this->assertSame(1, $task->points);
    }

    public function test_points_must_be_a_positive_whole_number(): void
    {
        $team = Team::factory()->create();
        $this->signIn('projectManager', team: $team);
        $base = ['title' => 'x', 'priority' => 'low', 'team_id' => $team->id];

        $this->post(route('tasks.store'), $base + ['points' => '0'])->assertSessionHasErrors('points');
        $this->post(route('tasks.store'), $base + ['points' => '2.5'])->assertSessionHasErrors('points');
        $this->post(route('tasks.store'), $base + ['points' => '101'])->assertSessionHasErrors('points');
        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_a_draft_is_published_by_moving_it_to_do_and_the_change_is_logged(): void
    {
        $pm = $this->signIn('projectManager');
        $task = Task::factory()->status(TaskStatus::Draft)->create(['team_id' => $pm->team_id]);

        $this->put(route('tasks.update', $task), ['status' => 'to_do'])->assertSessionHasNoErrors();

        $this->assertSame(TaskStatus::ToDo, $task->fresh()->status);
        $this->assertDatabaseHas('task_activities', ['task_id' => $task->id, 'action' => 'status_changed', 'actor_id' => $pm->id]);
    }

    public function test_a_draft_can_be_cancelled(): void
    {
        $pm = $this->signIn('projectManager');
        $task = Task::factory()->status(TaskStatus::Draft)->create(['team_id' => $pm->team_id]);

        $this->put(route('tasks.update', $task), ['status' => 'cancelled'])->assertSessionHasNoErrors();

        $this->assertSame(TaskStatus::Cancelled, $task->fresh()->status);
    }

    public function test_a_draft_cannot_jump_to_any_other_status_or_be_completed(): void
    {
        $pm = $this->signIn('projectManager');
        $task = Task::factory()->status(TaskStatus::Draft)->create(['team_id' => $pm->team_id]);

        $this->put(route('tasks.update', $task), ['status' => 'in_progress'])->assertSessionHas('error');
        $this->put(route('tasks.update', $task), ['status' => 'ready_for_review'])->assertSessionHas('error');
        $this->put(route('tasks.update', $task), ['status' => 'blocked', 'blocked_reason' => 'x'])->assertSessionHas('error');
        $this->post(route('tasks.complete', $task))->assertSessionHas('error');

        $this->assertSame(TaskStatus::Draft, $task->fresh()->status);
        $this->assertNull($task->fresh()->completed_at);
    }

    public function test_an_existing_task_cannot_be_turned_into_a_draft(): void
    {
        $pm = $this->signIn('projectManager');
        $task = Task::factory()->create(['team_id' => $pm->team_id]);

        $this->put(route('tasks.update', $task), ['status' => 'draft'])
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'A task cannot move from "To Do"'));

        $this->assertSame(TaskStatus::ToDo, $task->fresh()->status);
    }

    public function test_the_service_refuses_an_invalid_transition_and_changes_nothing(): void
    {
        $user = $this->makeUser('projectManager');
        $task = Task::factory()->status(TaskStatus::Draft)->create();

        $this->expectException(InvalidStatusTransitionException::class);

        try {
            app(TaskService::class)->changeStatus($task, TaskStatus::Completed, $user);
        } finally {
            $this->assertSame(TaskStatus::Draft, $task->fresh()->status);
            $this->assertDatabaseMissing('task_activities', ['task_id' => $task->id, 'action' => 'completed']);
        }
    }

    public function test_saving_a_task_with_its_current_status_is_not_a_transition(): void
    {
        $pm = $this->signIn('projectManager');
        $task = Task::factory()->status(TaskStatus::Draft)->create(['team_id' => $pm->team_id]);

        $this->put(route('tasks.update', $task), ['status' => 'draft', 'title' => 'Renamed draft'])->assertSessionHasNoErrors();

        $this->assertSame('Renamed draft', $task->fresh()->title);
        $this->assertSame(TaskStatus::Draft, $task->fresh()->status);
    }

    public function test_finished_tasks_can_still_be_reopened(): void
    {
        $pm = $this->signIn('projectManager');
        $done = Task::factory()->status(TaskStatus::Completed)->create(['team_id' => $pm->team_id]);
        $cancelled = Task::factory()->status(TaskStatus::Cancelled)->create(['team_id' => $pm->team_id]);

        $this->put(route('tasks.update', $done), ['status' => 'to_do'])->assertSessionHasNoErrors();
        $this->put(route('tasks.update', $cancelled), ['status' => 'to_do'])->assertSessionHasNoErrors();

        $this->assertSame(TaskStatus::ToDo, $done->fresh()->status);
        $this->assertSame(TaskStatus::ToDo, $cancelled->fresh()->status);
    }

    public function test_the_task_page_offers_only_the_allowed_statuses(): void
    {
        $pm = $this->signIn('projectManager');
        $draft = Task::factory()->status(TaskStatus::Draft)->create(['team_id' => $pm->team_id]);

        $this->get(route('tasks.show', $draft))->assertOk()
            ->assertSee('<option value="draft"', false)
            ->assertSee('<option value="to_do"', false)
            ->assertSee('<option value="cancelled"', false)
            ->assertDontSee('<option value="in_progress"', false)
            ->assertDontSee('<option value="completed"', false);
    }

    public function test_drafts_can_be_filtered_in_the_task_list(): void
    {
        $team = Team::factory()->create();
        $this->signIn(team: $team); // a member only sees the tasks of their own team
        Task::factory()->status(TaskStatus::Draft)->create(['title' => 'Only an idea', 'team_id' => $team->id]);
        Task::factory()->create(['title' => 'Committed work', 'team_id' => $team->id]);

        $this->get(route('tasks.index', ['status' => 'draft']))->assertOk()->assertSeeText('Only an idea')->assertDontSeeText('Committed work');
    }

    public function test_editing_points_through_update_is_validated(): void
    {
        $pm = $this->signIn('projectManager');
        $task = Task::factory()->create(['team_id' => $pm->team_id]);

        $this->put(route('tasks.update', $task), ['points' => 8])->assertSessionHasNoErrors();
        $this->assertSame(8, $task->fresh()->points);

        $this->put(route('tasks.update', $task), ['points' => 0])->assertSessionHasErrors('points');
        $this->assertSame(8, $task->fresh()->points);
    }
}
