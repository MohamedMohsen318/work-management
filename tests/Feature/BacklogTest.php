<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SprintStatus;
use App\Enums\TaskStatus;
use App\Services\Rules\SprintStateException;
use App\Services\Rules\TeamMismatchException;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Services\Operations\Work\BacklogService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BacklogTest extends TestCase
{
    use RefreshDatabase;

    public function test_backlog_lists_only_unfinished_unscheduled_tasks(): void
    {
        $team = Team::factory()->create();
        $this->signIn(null, $team);
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        Task::factory()->create(['title' => 'In backlog', 'team_id' => $team->id]);
        Task::factory()->create(['title' => 'Scheduled', 'team_id' => $team->id, 'sprint_id' => $sprint->id]);
        Task::factory()->status(TaskStatus::Completed)->create(['title' => 'Done long ago', 'team_id' => $team->id]);

        $this->get(route('backlog.index'))->assertOk()->assertSeeText('In backlog')->assertDontSeeText('Scheduled')->assertDontSeeText('Done long ago');
    }

    public function test_tasks_move_into_a_sprint_of_their_own_team(): void
    {
        $pm = $this->signIn('projectManager');
        $team = Team::factory()->create();
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        $tasks = Task::factory()->count(3)->create(['team_id' => $team->id]);

        $this->post(route('backlog.move'), ['task_ids' => $tasks->pluck('id')->all(), 'destination' => 'sprint', 'sprint_id' => $sprint->id])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame(3, Task::query()->where('sprint_id', $sprint->id)->count());
        $this->assertDatabaseHas('task_activities', ['task_id' => $tasks[0]->id, 'action' => 'moved_to_sprint', 'actor_id' => $pm->id]);
    }

    public function test_a_single_foreign_task_blocks_the_whole_move_and_nothing_changes(): void
    {
        $this->signIn('projectManager');
        $team = Team::factory()->create();
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        $mine = Task::factory()->create(['team_id' => $team->id]);
        $foreign = Task::factory()->create(); // another team

        $this->post(route('backlog.move'), ['task_ids' => [$mine->id, $foreign->id], 'destination' => 'sprint', 'sprint_id' => $sprint->id])
            ->assertSessionHas('error');

        $this->assertNull($mine->fresh()->sprint_id, 'the valid task must not move either (transaction rolled back)');
        $this->assertNull($foreign->fresh()->sprint_id);
        $this->assertDatabaseMissing('task_activities', ['action' => 'moved_to_sprint']);
    }

    public function test_closed_sprints_do_not_accept_tasks(): void
    {
        $this->signIn('projectManager');
        $team = Team::factory()->create();
        $closed = Sprint::factory()->completed()->create(['team_id' => $team->id]);
        $task = Task::factory()->create(['team_id' => $team->id]);

        $this->post(route('backlog.move'), ['task_ids' => [$task->id], 'destination' => 'sprint', 'sprint_id' => $closed->id])->assertSessionHas('error');
        $this->assertNull($task->fresh()->sprint_id);
    }

    public function test_tasks_already_in_a_sprint_cannot_be_moved_from_the_backlog_screen(): void
    {
        $this->signIn('projectManager');
        $team = Team::factory()->create();
        $a = Sprint::factory()->active()->create(['team_id' => $team->id]);
        $b = Sprint::factory()->create(['team_id' => $team->id, 'start_date' => now()->addMonth(), 'end_date' => now()->addMonths(2)]);
        $task = Task::factory()->create(['team_id' => $team->id, 'sprint_id' => $a->id]);

        $this->post(route('backlog.move'), ['task_ids' => [$task->id], 'destination' => 'sprint', 'sprint_id' => $b->id])->assertSessionHas('error');
        $this->assertSame($a->id, $task->fresh()->sprint_id);
    }

    /** @return array<string, array{SprintStatus}> */
    public static function closedStatuses(): array
    {
        return ['completed' => [SprintStatus::Completed], 'cancelled' => [SprintStatus::Cancelled]];
    }

    #[DataProvider('closedStatuses')]
    public function test_moving_a_task_into_a_closed_sprint_throws_and_changes_nothing(SprintStatus $status): void
    {
        $pm = $this->makeUser('projectManager');
        $team = Team::factory()->create();
        $closed = Sprint::factory()->status($status)->create(['team_id' => $team->id]);
        $task = Task::factory()->create(['team_id' => $team->id]);

        try {
            app(BacklogService::class)->moveToSprint([$task->id], $closed->id, $pm);
            $this->fail('A closed sprint must not accept a task.');
        } catch (SprintStateException) {
            $this->assertNull($task->fresh()->sprint_id);
            $this->assertDatabaseMissing('task_activities', ['task_id' => $task->id, 'action' => 'moved_to_sprint']);
        }
    }

    public function test_moving_a_task_into_another_teams_sprint_throws_and_changes_nothing(): void
    {
        $pm = $this->makeUser('projectManager');
        $sprint = Sprint::factory()->active()->create(); // belongs to its own team
        $task = Task::factory()->create(); // belongs to another team

        try {
            app(BacklogService::class)->moveToSprint([$task->id], $sprint->id, $pm);
            $this->fail('A sprint of another team must not accept the task.');
        } catch (TeamMismatchException $e) {
            $this->assertSame($task->reference, $e->reference);
            $this->assertNull($task->fresh()->sprint_id);
        }
    }

    public function test_moving_into_a_sprint_that_does_not_exist_is_refused(): void
    {
        $pm = $this->makeUser('projectManager');
        $task = Task::factory()->create();

        $this->expectException(ModelNotFoundException::class);

        app(BacklogService::class)->moveToSprint([$task->id], 999999, $pm);
    }

    public function test_the_keep_in_backlog_option_is_gone_and_a_post_with_it_changes_nothing(): void
    {
        $this->signIn('projectManager');
        $task = Task::factory()->create();

        $this->post(route('backlog.move'), ['task_ids' => [$task->id], 'destination' => 'backlog'])->assertSessionHasErrors('destination');
        $this->assertNull($task->fresh()->sprint_id);
        $this->assertDatabaseMissing('task_activities', ['task_id' => $task->id, 'action' => 'moved_to_backlog']);
    }

    public function test_validation_requires_tasks_and_a_sprint(): void
    {
        $this->signIn('projectManager')->update(['locale' => 'ar']);

        $this->post(route('backlog.move'), ['destination' => 'sprint'])
            ->assertSessionHasErrors(['task_ids' => 'اختر مهمة واحدة على الأقل.', 'sprint_id' => 'اختر السبرنت الوجهة.']);
    }

    public function test_only_managers_can_move_backlog_items(): void
    {
        $task = Task::factory()->create();
        $sprint = Sprint::factory()->active()->create(['team_id' => $task->team_id]);

        foreach ([null, 'outsider'] as $state) {
            $this->actingAs($this->makeUser($state))->post(route('backlog.move'), ['task_ids' => [$task->id], 'destination' => 'sprint', 'sprint_id' => $sprint->id])->assertForbidden();
        }

        $this->assertNull($task->fresh()->sprint_id);
    }
}
