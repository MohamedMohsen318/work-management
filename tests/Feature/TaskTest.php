<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_task_is_created_in_the_backlog_with_checklist_links_and_assignees(): void
    {
        $team = Team::factory()->create();
        $actor = $this->signIn('projectManager', team: $team);
        $assignee = $this->makeUser(team: $team);

        $this->post(route('tasks.store'), [
            'title' => 'Add audit logging', 'priority' => 'high', 'team_id' => $team->id, 'assignee_ids' => [$assignee->id],
            'checklist' => ['Design', '', 'Implement'], 'links' => ['https://example.test/spec'],
        ])->assertSessionHasNoErrors();

        $task = Task::query()->with(['checklistItems', 'links'])->firstOrFail();
        $this->assertSame('TSK-'.(1000 + $task->id), $task->reference);
        $this->assertTrue($task->isBacklog());
        $this->assertSame(TaskStatus::ToDo, $task->status);
        $this->assertSame(['Design', 'Implement'], $task->checklistItems->pluck('title')->all());
        $this->assertCount(1, $task->links);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $assignee->id, 'type' => 'assigned']);
        $this->assertDatabaseHas('activity_logs', ['subject_id' => $task->id, 'event' => 'created', 'causer_id' => $actor->id]);
    }

    public function test_a_task_cannot_be_created_in_a_sprint_of_another_team(): void
    {
        $team = Team::factory()->create();
        // Adding a task to a sprint is for admins / project managers (TaskTeamScopeTest covers the member case: 403),
        // so the sprint-team rule is exercised by a project manager. Every assertion below is unchanged.
        $this->signIn('projectManager', $team);
        $foreignSprint = Sprint::factory()->active()->create();

        $this->post(route('tasks.store'), ['title' => 'Nope', 'priority' => 'low', 'team_id' => $team->id, 'sprint_id' => $foreignSprint->id])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_blocking_requires_a_reason_and_unblocking_clears_it(): void
    {
        $user = $this->signIn('projectManager');
        $task = Task::factory()->create(['status' => TaskStatus::InProgress, 'created_by' => $user->id, 'team_id' => $user->team_id]);

        $this->put(route('tasks.update', $task), ['status' => 'blocked'])->assertSessionHasErrors('blocked_reason');

        $this->put(route('tasks.update', $task), ['status' => 'blocked', 'blocked_reason' => 'Waiting for IdP configuration'])->assertSessionHasNoErrors();
        $task->refresh();
        $this->assertSame(TaskStatus::Blocked, $task->status);
        $this->assertSame('Waiting for IdP configuration', $task->blocked_reason);
        $this->assertNotNull($task->blocked_at);

        $this->put(route('tasks.update', $task), ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $task->refresh();
        $this->assertNull($task->blocked_reason);
        $this->assertNull($task->blocked_at);
    }

    public function test_completing_a_task_ticks_the_checklist_and_sets_the_timestamp(): void
    {
        $pm = $this->signIn('projectManager');
        $task = Task::factory()->create(['status' => TaskStatus::InProgress, 'team_id' => $pm->team_id]);
        $task->checklistItems()->createMany([['title' => 'a', 'position' => 0], ['title' => 'b', 'position' => 1, 'is_done' => true]]);

        $this->post(route('tasks.complete', $task))->assertSessionHasNoErrors();

        $task->refresh();
        $this->assertSame(TaskStatus::Completed, $task->status);
        $this->assertNotNull($task->completed_at);
        $this->assertSame(100, $task->checklistPercent());
        $this->assertDatabaseHas('activity_logs', ['subject_id' => $task->id, 'event' => 'task_completed']);
    }

    public function test_reopening_a_completed_task_clears_completed_at(): void
    {
        $pm = $this->signIn('projectManager');
        $task = Task::factory()->status(TaskStatus::Completed)->create(['team_id' => $pm->team_id]);
        $this->assertNotNull($task->fresh()->completed_at);

        $this->put(route('tasks.update', $task), ['status' => 'in_progress']);

        $this->assertNull($task->fresh()->completed_at);
    }

    public function test_checklist_items_can_be_added_toggled_and_removed(): void
    {
        $user = $this->signIn('projectManager');
        $task = Task::factory()->create(['created_by' => $user->id, 'team_id' => $user->team_id]);

        $this->post(route('tasks.checklist.store', $task), ['title' => 'Write tests'])->assertSessionHasNoErrors();
        $item = $task->checklistItems()->firstOrFail();

        $this->patch(route('checklist.update', $item), ['is_done' => '1']);
        $this->assertTrue($item->fresh()->is_done);
        $this->assertNotNull($item->fresh()->completed_at);

        $this->patch(route('checklist.update', $item), ['is_done' => '0']);
        $this->assertFalse($item->fresh()->is_done);

        $this->delete(route('checklist.destroy', $item));
        $this->assertDatabaseCount('checklist_items', 0);
    }

    public function test_only_involved_members_can_change_a_task(): void
    {
        $user = $this->signIn();
        $task = Task::factory()->create(['team_id' => $user->team_id]); // same team: visible, but not involved => 403 (another team would be 404)

        $this->put(route('tasks.update', $task), ['title' => 'x'])->assertForbidden();
        $this->post(route('tasks.checklist.store', $task), ['title' => 'x'])->assertForbidden();
        $this->post(route('tasks.complete', $task))->assertForbidden();
    }

    public function test_an_assignee_completes_their_task_but_does_not_edit_it(): void
    {
        // Phase 2: editing a task is a manager's decision, completing one is the assignee's (TaskTeamGuard).
        $user = $this->signIn();
        $task = Task::factory()->create(['team_id' => $user->team_id, 'status' => TaskStatus::InProgress]);
        $task->assignees()->attach($user);

        $this->put(route('tasks.update', $task), ['title' => 'Renamed by assignee'])->assertForbidden();
        $this->assertNotSame('Renamed by assignee', $task->fresh()->title);

        $this->post(route('tasks.complete', $task))->assertSessionHasNoErrors();
        $this->assertSame(TaskStatus::Completed, $task->fresh()->status);
    }

    public function test_moving_a_sprint_task_to_a_foreign_sprint_is_refused(): void
    {
        $pm = $this->signIn('projectManager');
        $team = $pm->team;
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        $task = Task::factory()->create(['team_id' => $team->id, 'sprint_id' => $sprint->id]);
        $foreign = Sprint::factory()->create();

        $this->put(route('tasks.update', $task), ['sprint_id' => $foreign->id])->assertSessionHas('error');
        $this->assertSame($sprint->id, $task->fresh()->sprint_id);
    }

    public function test_task_list_filters_by_sprint_backlog_and_assignee(): void
    {
        $team = Team::factory()->create();
        $this->signIn(team: $team); // a member only sees the tasks of their own team
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        $inSprint = Task::factory()->create(['title' => 'Sprint work', 'team_id' => $team->id, 'sprint_id' => $sprint->id]);
        Task::factory()->create(['title' => 'Backlog work', 'team_id' => $team->id]);

        $this->get(route('tasks.index', ['sprint' => 'backlog']))->assertSeeText('Backlog work')->assertDontSeeText('Sprint work');
        $this->get(route('tasks.index', ['sprint' => $sprint->id]))->assertSeeText('Sprint work')->assertDontSeeText('Backlog work');

        $inSprint->assignees()->attach($me = $this->makeUser());
        $this->get(route('tasks.index', ['assignee_ids' => [$me->id]]))->assertSeeText('Sprint work')->assertDontSeeText('Backlog work');
    }
}
