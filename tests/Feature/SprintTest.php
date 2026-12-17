<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SprintStatus;
use App\Enums\TaskStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SprintTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        // the same team the signed-in manager belongs to, or every sprint write is refused by the team rule
        $this->team = $this->defaultTeam();
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Web Platform – Sprint 12', 'team_id' => $this->team->id, 'goal' => 'Deliver the user profile v2 features and fix defects.',
            'status' => 'planned', 'start_date' => '2030-03-10', 'end_date' => '2030-03-21',
        ];
    }

    public function test_project_manager_creates_a_planned_sprint(): void
    {
        $this->signIn('projectManager');

        $this->post(route('sprints.store'), $this->payload())->assertSessionHasNoErrors();

        $sprint = Sprint::query()->firstOrFail();
        $this->assertSame(SprintStatus::Planned, $sprint->status);
        $this->assertNull($sprint->active_team_id);
        $this->assertDatabaseHas('sprint_activities', ['sprint_id' => $sprint->id, 'action' => 'created']);
    }

    public function test_sprint_rules_are_validated_in_arabic(): void
    {
        $this->signIn('projectManager')->update(['locale' => 'ar']);

        $this->post(route('sprints.store'), $this->payload(['name' => 'S12', 'goal' => 'Fix stuff', 'end_date' => '2030-03-01']))
            ->assertSessionHasErrors(['name', 'goal', 'end_date']);

        $errors = session('errors')->getBag('default');
        $this->assertStringContainsString('الأقل', $errors->first('name'));
        $this->assertSame('لا يمكن أن يسبق تاريخ النهاية تاريخ البداية.', $errors->first('end_date'));
    }

    public function test_open_sprints_of_the_same_team_cannot_overlap(): void
    {
        $this->signIn('projectManager');
        Sprint::factory()->create(['team_id' => $this->team->id, 'start_date' => '2030-03-08', 'end_date' => '2030-03-15']);

        $this->post(route('sprints.store'), $this->payload())->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('sprints', 1);
    }

    public function test_only_one_active_sprint_per_team_is_enforced_by_the_service(): void
    {
        $this->signIn('projectManager');
        Sprint::factory()->active()->create(['team_id' => $this->team->id, 'start_date' => '2030-01-01', 'end_date' => '2030-01-14']);

        $this->post(route('sprints.store'), $this->payload(['status' => 'active']))->assertSessionHas('error');
        $this->assertSame(1, Sprint::query()->active()->count());
    }

    public function test_the_database_itself_refuses_a_second_active_sprint_for_a_team(): void
    {
        Sprint::factory()->active()->create(['team_id' => $this->team->id]);

        $this->expectException(QueryException::class);
        Sprint::factory()->active()->create(['team_id' => $this->team->id]);
    }

    public function test_different_teams_can_each_have_an_active_sprint(): void
    {
        Sprint::factory()->active()->create(['team_id' => $this->team->id]);
        Sprint::factory()->active()->create(['team_id' => Team::factory()->create()->id]);

        $this->assertSame(2, Sprint::query()->active()->count());
    }

    public function test_activating_a_planned_sprint_fails_while_another_is_active(): void
    {
        $this->signIn('projectManager');
        Sprint::factory()->active()->create(['team_id' => $this->team->id]);
        $planned = Sprint::factory()->create(['team_id' => $this->team->id]);

        $this->post(route('sprints.activate', $planned))->assertSessionHas('error');
        $this->assertSame(SprintStatus::Planned, $planned->fresh()->status);
    }

    /** @return array{0: Sprint, 1: Sprint, 2: Task, 3: Task, 4: Task} */
    private function activeSprintWithWork(): array
    {
        $current = Sprint::factory()->active()->create(['team_id' => $this->team->id, 'start_date' => now()->subDays(10), 'end_date' => now()->addDays(3)]);
        $next = Sprint::factory()->create(['team_id' => $this->team->id, 'start_date' => now()->addDays(4), 'end_date' => now()->addDays(17)]);
        $done = Task::factory()->status(TaskStatus::Completed)->create(['team_id' => $this->team->id, 'sprint_id' => $current->id]);
        $open = Task::factory()->status(TaskStatus::InProgress)->create(['team_id' => $this->team->id, 'sprint_id' => $current->id]);
        $blocked = Task::factory()->blocked('Waiting for IdP')->create(['team_id' => $this->team->id, 'sprint_id' => $current->id]);

        return [$current, $next, $done, $open, $blocked];
    }

    public function test_completing_a_sprint_can_carry_unfinished_tasks_into_the_next_sprint(): void
    {
        $pm = $this->signIn('projectManager');
        [$current, $next, $done, $open, $blocked] = $this->activeSprintWithWork();
        $teammate = $this->makeUser(team: $this->team);

        $this->post(route('sprints.complete', $current), ['mode' => 'next_sprint', 'destination_sprint_id' => $next->id])->assertSessionHasNoErrors();

        $current->refresh();
        $this->assertSame(SprintStatus::Completed, $current->status);
        $this->assertNull($current->active_team_id, 'completing frees the "active" slot of the team');
        $this->assertSame($pm->id, $current->completed_by);
        $this->assertSame($current->id, $done->fresh()->sprint_id, 'finished work stays in the closed sprint');
        $this->assertSame($next->id, $open->fresh()->sprint_id);
        $this->assertSame($current->id, $open->fresh()->carried_over_from_sprint_id);
        $this->assertSame('Waiting for IdP', $blocked->fresh()->carry_over_reason);
        $this->assertDatabaseHas('sprint_activities', ['sprint_id' => $current->id, 'action' => 'sprint_completed']);
        $this->assertDatabaseHas('task_activities', ['task_id' => $open->id, 'action' => 'moved_to_sprint']);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $teammate->id, 'type' => 'sprint_completed']);
        $this->assertDatabaseMissing('user_notifications', ['user_id' => $pm->id, 'type' => 'sprint_completed']);
    }

    public function test_completing_a_sprint_can_return_unfinished_tasks_to_the_backlog(): void
    {
        $this->signIn('projectManager');
        [$current, , , $open, $blocked] = $this->activeSprintWithWork();

        $this->post(route('sprints.complete', $current), ['mode' => 'backlog'])->assertSessionHasNoErrors();

        $this->assertNull($open->fresh()->sprint_id);
        $this->assertNull($blocked->fresh()->sprint_id);
        $this->assertSame($current->id, $open->fresh()->carried_over_from_sprint_id);
        $this->assertDatabaseHas('task_activities', ['task_id' => $open->id, 'action' => 'moved_to_backlog']);
    }

    public function test_a_failed_completion_is_rolled_back_completely(): void
    {
        $this->signIn('projectManager');
        [$current, , , $open] = $this->activeSprintWithWork();
        $foreign = Sprint::factory()->create(); // other team => invalid destination

        $this->post(route('sprints.complete', $current), ['mode' => 'next_sprint', 'destination_sprint_id' => $foreign->id])->assertSessionHas('error');

        $this->assertSame(SprintStatus::Active, $current->fresh()->status);
        $this->assertSame($current->id, $open->fresh()->sprint_id);
        $this->assertNull($open->fresh()->carried_over_from_sprint_id);
        $this->assertDatabaseMissing('sprint_activities', ['action' => 'sprint_completed']);
    }

    public function test_choosing_next_sprint_without_a_destination_is_refused_when_there_is_unfinished_work(): void
    {
        $this->signIn('projectManager');
        [$current] = $this->activeSprintWithWork();

        $this->post(route('sprints.complete', $current), ['mode' => 'next_sprint'])->assertSessionHas('error');
        $this->assertSame(SprintStatus::Active, $current->fresh()->status);
    }

    public function test_only_an_active_sprint_can_be_completed(): void
    {
        $this->signIn('projectManager');
        $planned = Sprint::factory()->create(['team_id' => $this->team->id]);

        $this->post(route('sprints.complete', $planned), ['mode' => 'backlog'])->assertSessionHas('error');
        $this->assertSame(SprintStatus::Planned, $planned->fresh()->status);
    }

    public function test_cancelling_returns_unfinished_tasks_to_the_backlog(): void
    {
        $this->signIn('projectManager');
        [$current, , $done, $open] = $this->activeSprintWithWork();

        $this->post(route('sprints.cancel', $current))->assertSessionHasNoErrors();

        $this->assertSame(SprintStatus::Cancelled, $current->fresh()->status);
        $this->assertNull($open->fresh()->sprint_id);
        $this->assertSame($current->id, $done->fresh()->sprint_id);
    }

    public function test_members_and_the_operations_team_cannot_manage_sprints(): void
    {
        $sprint = Sprint::factory()->active()->create(['team_id' => $this->team->id]);

        // A member of the sprint's team sees it but may not manage it: 403.
        $this->actingAs($this->makeUser(null, $this->team));
        $this->get(route('sprints.index'))->assertOk();
        $this->get(route('sprints.create'))->assertForbidden();
        $this->post(route('sprints.store'), $this->payload())->assertForbidden();
        $this->post(route('sprints.complete', $sprint), ['mode' => 'backlog'])->assertForbidden();
        $this->post(route('sprints.cancel', $sprint))->assertForbidden();

        // Phase 2 removed the read-only client role: an operations member is staff, so the sprint list is theirs to
        // read and nothing in it is theirs to change. Sprint planning is technical work (TaskTeamGuard::canPlanSprints).
        $this->actingAs($this->makeUser('outsider', $this->team));
        $this->get(route('sprints.index'))->assertOk();
        $this->get(route('sprints.create'))->assertForbidden();
        $this->post(route('sprints.store'), $this->payload())->assertForbidden();
        $this->post(route('sprints.complete', $sprint), ['mode' => 'backlog'])->assertForbidden();
        $this->post(route('sprints.cancel', $sprint))->assertForbidden();

        // A sprint of another team is not theirs to read: it reads as missing (404).
        $foreign = Sprint::factory()->active()->create(['team_id' => Team::factory()->create()->id]);
        $this->get(route('sprints.show', $foreign))->assertNotFound();
    }

    public function test_closed_sprints_cannot_be_edited(): void
    {
        $this->signIn('projectManager');
        $sprint = Sprint::factory()->completed()->create(['team_id' => $this->team->id]);

        $this->put(route('sprints.update', $sprint), ['name' => 'Renamed sprint', 'goal' => 'A long enough goal sentence.', 'start_date' => '2030-01-01', 'end_date' => '2030-01-10'])
            ->assertSessionHas('error');
        $this->assertNotSame('Renamed sprint', $sprint->fresh()->name);
    }

    public function test_sprint_page_shows_progress_workload_and_the_completion_dialog(): void
    {
        $this->signIn('projectManager');
        [$current, , , $open] = $this->activeSprintWithWork();
        $open->assignees()->attach(User::factory()->create(['name' => 'Alex Reed', 'team_id' => $this->team->id]));

        $this->get(route('sprints.show', $current))->assertOk()
            ->assertSeeText('Alex Reed')->assertSeeText($open->reference)->assertSeeText('Waiting for IdP')->assertSee('Complete sprint', false);
    }
}
