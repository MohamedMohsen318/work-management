<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SprintStatus;
use App\Enums\TaskStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Services\Operations\Work\TaskService;
use App\Services\Rules\SprintStateException;
use App\Services\Rules\TeamMismatchException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\LoadsTaskAreaRoutes;
use Tests\TestCase;

class StalledTaskMoveTest extends TestCase
{
    use LoadsTaskAreaRoutes, RefreshDatabase;

    private Team $team;

    private Sprint $current;

    private Sprint $next;

    private Task $stalled;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadTaskAreaRoutes();

        // the same team the signed-in manager belongs to, or the team rule refuses every move
        $this->team = $this->defaultTeam();
        $this->current = Sprint::factory()->active()->create(['team_id' => $this->team->id]);
        $this->next = Sprint::factory()->create(['team_id' => $this->team->id, 'start_date' => now()->addMonth(), 'end_date' => now()->addMonths(2)]);
        $this->stalled = Task::factory()->blocked('Waiting for the vendor')->create(['team_id' => $this->team->id, 'sprint_id' => $this->current->id]);
    }

    public function test_a_stalled_task_moves_to_another_sprint_of_its_team_and_stays_blocked(): void
    {
        $pm = $this->signIn('projectManager');

        $this->post(route('tasks.stalled.move', $this->stalled), ['sprint_id' => $this->next->id])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $task = $this->stalled->fresh();
        $this->assertSame($this->next->id, $task->sprint_id);
        $this->assertSame(TaskStatus::Blocked, $task->status);
        $this->assertSame('Waiting for the vendor', $task->blocked_reason);
        $this->assertDatabaseHas('task_activities', ['task_id' => $task->id, 'action' => 'moved_to_sprint', 'actor_id' => $pm->id]);
    }

    public function test_a_stalled_task_goes_back_to_the_backlog_and_stays_blocked(): void
    {
        $pm = $this->signIn('projectManager');

        $this->post(route('tasks.stalled.move', $this->stalled), ['sprint_id' => ''])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $task = $this->stalled->fresh();
        $this->assertNull($task->sprint_id);
        $this->assertSame(TaskStatus::Blocked, $task->status);
        $this->assertDatabaseHas('task_activities', ['task_id' => $task->id, 'action' => 'moved_to_backlog', 'actor_id' => $pm->id]);
    }

    public function test_a_sprint_of_another_team_is_refused_and_nothing_changes(): void
    {
        $this->signIn('projectManager');
        $foreign = Sprint::factory()->active()->create();

        $this->post(route('tasks.stalled.move', $this->stalled), ['sprint_id' => $foreign->id])->assertSessionHas('error');

        $this->assertSame($this->current->id, $this->stalled->fresh()->sprint_id);
        $this->assertDatabaseMissing('task_activities', ['task_id' => $this->stalled->id, 'action' => 'moved_to_sprint']);
    }

    public function test_a_closed_sprint_is_refused(): void
    {
        $this->signIn('projectManager');
        $closed = Sprint::factory()->completed()->create(['team_id' => $this->team->id]);

        $this->post(route('tasks.stalled.move', $this->stalled), ['sprint_id' => $closed->id])->assertSessionHas('error');

        $this->assertSame($this->current->id, $this->stalled->fresh()->sprint_id);
    }

    public function test_a_cancelled_sprint_is_refused(): void
    {
        $this->signIn('projectManager');
        $cancelled = Sprint::factory()->status(SprintStatus::Cancelled)->create(['team_id' => $this->team->id]);

        $this->post(route('tasks.stalled.move', $this->stalled), ['sprint_id' => $cancelled->id])->assertSessionHas('error');

        $this->assertSame($this->current->id, $this->stalled->fresh()->sprint_id);
        $this->assertDatabaseMissing('task_activities', ['task_id' => $this->stalled->id, 'action' => 'moved_to_sprint']);
    }

    public function test_the_move_decides_on_the_sprint_as_it_is_in_the_database_not_on_the_copy_the_caller_holds(): void
    {
        $pm = $this->makeUser('projectManager');
        $stale = Sprint::query()->findOrFail($this->next->id); // still "planned" in memory

        Sprint::query()->whereKey($this->next->id)->update(['status' => SprintStatus::Cancelled->value]); // closed in the meantime

        try {
            app(TaskService::class)->moveStalled($this->stalled, $stale, $pm);
            $this->fail('The sprint was cancelled: the task must not enter it.');
        } catch (SprintStateException) {
            $this->assertSame($this->current->id, $this->stalled->fresh()->sprint_id);
        }
    }

    /** @return array<string, array{SprintStatus}> */
    public static function closedStatuses(): array
    {
        return ['completed' => [SprintStatus::Completed], 'cancelled' => [SprintStatus::Cancelled]];
    }

    #[DataProvider('closedStatuses')]
    public function test_updating_a_task_into_a_closed_sprint_throws_and_changes_nothing(SprintStatus $status): void
    {
        $pm = $this->makeUser('projectManager');
        $closed = Sprint::factory()->status($status)->create(['team_id' => $this->team->id]);
        $backlogTask = Task::factory()->create(['team_id' => $this->team->id]);

        try {
            app(TaskService::class)->update($backlogTask, ['sprint_id' => $closed->id], $pm);
            $this->fail('A closed sprint must not accept a task.');
        } catch (SprintStateException) {
            $this->assertNull($backlogTask->fresh()->sprint_id);
            $this->assertDatabaseMissing('task_activities', ['task_id' => $backlogTask->id, 'action' => 'moved_to_sprint']);
        }
    }

    public function test_updating_a_task_into_another_teams_sprint_throws_and_changes_nothing(): void
    {
        $pm = $this->makeUser('projectManager');
        $foreign = Sprint::factory()->active()->create();
        $backlogTask = Task::factory()->create(['team_id' => $this->team->id]);

        $this->expectException(TeamMismatchException::class);

        try {
            app(TaskService::class)->update($backlogTask, ['sprint_id' => $foreign->id], $pm);
        } finally {
            $this->assertNull($backlogTask->fresh()->sprint_id);
        }
    }

    #[DataProvider('closedStatuses')]
    public function test_creating_a_task_inside_a_closed_sprint_throws_and_creates_nothing(SprintStatus $status): void
    {
        $admin = $this->makeUser('admin');
        $closed = Sprint::factory()->status($status)->create(['team_id' => $this->team->id]);
        $before = Task::query()->count();

        try {
            app(TaskService::class)->create(['title' => 'Late arrival', 'priority' => 'medium', 'team_id' => $this->team->id, 'sprint_id' => $closed->id], $admin);
            $this->fail('A closed sprint must not accept a new task.');
        } catch (SprintStateException) {
            $this->assertSame($before, Task::query()->count());
        }
    }

    public function test_moving_to_the_sprint_it_is_already_in_is_refused(): void
    {
        $this->signIn('projectManager');

        $this->post(route('tasks.stalled.move', $this->stalled), ['sprint_id' => $this->current->id])->assertSessionHas('error');

        $this->assertSame($this->current->id, $this->stalled->fresh()->sprint_id);
        $this->assertDatabaseMissing('task_activities', ['task_id' => $this->stalled->id, 'action' => 'moved_to_sprint']);
    }

    public function test_only_a_blocked_task_inside_a_sprint_can_be_moved_from_this_screen(): void
    {
        $this->signIn('projectManager');
        $working = Task::factory()->status(TaskStatus::InProgress)->create(['team_id' => $this->team->id, 'sprint_id' => $this->current->id]);
        $blockedInBacklog = Task::factory()->blocked()->create(['team_id' => $this->team->id]);

        $this->post(route('tasks.stalled.move', $working), ['sprint_id' => $this->next->id])->assertSessionHas('error');
        $this->post(route('tasks.stalled.move', $blockedInBacklog), ['sprint_id' => $this->next->id])->assertSessionHas('error');

        $this->assertSame($this->current->id, $working->fresh()->sprint_id);
        $this->assertNull($blockedInBacklog->fresh()->sprint_id);
    }

    public function test_the_destination_field_is_required_and_must_exist(): void
    {
        $this->signIn('projectManager');

        $this->post(route('tasks.stalled.move', $this->stalled), [])->assertSessionHasErrors('sprint_id');
        $this->post(route('tasks.stalled.move', $this->stalled), ['sprint_id' => 999999])->assertSessionHasErrors('sprint_id');

        $this->assertSame($this->current->id, $this->stalled->fresh()->sprint_id);
    }

    public function test_only_admins_and_project_managers_can_move_a_stalled_task(): void
    {
        $member = $this->makeUser(team: $this->team);
        $this->stalled->assignees()->attach($member); // being the assignee is not enough
        $this->actingAs($member)->post(route('tasks.stalled.move', $this->stalled), ['sprint_id' => $this->next->id])->assertForbidden();

        // somebody from another team does not see the task at all: the route answers 404 before any policy runs
        $this->actingAs($this->makeUser(null, Team::factory()->create()))->post(route('tasks.stalled.move', $this->stalled), ['sprint_id' => $this->next->id])->assertNotFound();

        $this->assertSame($this->current->id, $this->stalled->fresh()->sprint_id);

        $this->actingAs($this->makeUser('admin'))->post(route('tasks.stalled.move', $this->stalled), ['sprint_id' => $this->next->id])->assertSessionHasNoErrors();
        $this->assertSame($this->next->id, $this->stalled->fresh()->sprint_id);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get(route('tasks.stalled.index'))->assertRedirect(route('login'));
        $this->post(route('tasks.stalled.move', $this->stalled), ['sprint_id' => $this->next->id])->assertRedirect(route('login'));
    }

    public function test_the_list_shows_only_blocked_tasks_inside_a_sprint(): void
    {
        $this->signIn('projectManager');
        Task::factory()->create(['title' => 'Plain sprint work', 'team_id' => $this->team->id, 'sprint_id' => $this->current->id]);
        Task::factory()->blocked()->create(['title' => 'Blocked in backlog', 'team_id' => $this->team->id]);
        $this->stalled->update(['title' => 'Blocked in sprint']);

        $this->get(route('tasks.stalled.index'))->assertOk()
            ->assertSeeText('Blocked in sprint')->assertSeeText('Waiting for the vendor')
            ->assertDontSeeText('Plain sprint work')->assertDontSeeText('Blocked in backlog');
    }

    public function test_the_move_form_is_hidden_from_people_who_cannot_use_it(): void
    {
        $this->actingAs($this->makeUser(team: $this->team));
        $this->get(route('tasks.stalled.index'))->assertOk()->assertDontSee(route('tasks.stalled.move', $this->stalled), false);

        $this->actingAs($this->makeUser('projectManager'));
        $this->get(route('tasks.stalled.index'))->assertOk()->assertSee(route('tasks.stalled.move', $this->stalled), false);
    }

    public function test_the_page_renders_in_arabic(): void
    {
        $this->signIn('projectManager')->update(['locale' => 'ar']);

        $this->get(route('tasks.stalled.index'))->assertOk()->assertSeeText('المهام المتوقفة');
    }
}
