<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Services\Operations\Work\TaskLookupService;
use App\Services\Operations\Work\TaskService;
use App\Services\Rules\TaskScopeException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Team scope of tasks. Phase 2 moved the first line of this: creating and editing a task is a manager's decision
 * (TaskTeamGuard::canManage), a member completes what is assigned to them, and the owner keeps every power. Every
 * rule below is the rule TaskTeamGuard and TaskPolicy enforce: a manager works inside their own team, the owner
 * anywhere, a task's team never changes for anybody, and the screens list only the people and teams the viewer may
 * use.
 */
class TaskTeamScopeTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private Team $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
        $this->other = Team::factory()->create();
    }

    /** @return array<string, mixed> */
    private function payload(Team $team, array $extra = []): array
    {
        return $extra + ['title' => 'Scoped task', 'priority' => 'low', 'team_id' => $team->id];
    }

    // ------------------------------------------------------------------ creating

    public function test_a_manager_creates_a_task_for_their_own_team_with_teammates(): void
    {
        $this->signIn('projectManager', team: $this->team);
        $mate = $this->makeUser(team: $this->team);

        $this->post(route('tasks.store'), $this->payload($this->team, ['assignee_ids' => [$mate->id]]))->assertSessionHasNoErrors();

        $task = Task::query()->firstOrFail();
        $this->assertSame($this->team->id, $task->team_id);
        $this->assertSame([$mate->id], $task->assignees()->pluck('users.id')->all());
    }

    public function test_a_member_cannot_create_a_task_at_all_and_a_manager_not_in_another_team(): void
    {
        // A member plans nothing, so the member is refused before the team is even read; a manager reaches the team
        // rule and is refused there (TaskTeamGuard::canUseTeam).
        $this->signIn(team: $this->team);

        $this->post(route('tasks.store'), $this->payload($this->team))->assertForbidden();

        $this->signIn('projectManager', team: $this->team);

        $this->post(route('tasks.store'), $this->payload($this->other))->assertForbidden();

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_a_member_without_a_team_cannot_create_a_task_anywhere(): void
    {
        $this->actingAs($this->makeUser(attributes: ['team_id' => null]));

        $this->post(route('tasks.store'), $this->payload($this->team))->assertForbidden();

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_a_missing_team_is_a_validation_error_not_a_403(): void
    {
        $this->signIn('projectManager', team: $this->team);

        $this->post(route('tasks.store'), ['title' => 'No team', 'priority' => 'low'])->assertSessionHasErrors('team_id');
    }

    public function test_the_owner_creates_a_task_for_any_team_and_a_manager_for_their_own(): void
    {
        $this->actingAs($this->makeUser('admin', $this->team));

        $this->post(route('tasks.store'), $this->payload($this->other, ['title' => 'By the owner']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tasks', ['title' => 'By the owner', 'team_id' => $this->other->id]);

        $this->actingAs($this->makeUser('projectManager', $this->team));

        $this->post(route('tasks.store'), $this->payload($this->team, ['title' => 'By the manager']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tasks', ['title' => 'By the manager', 'team_id' => $this->team->id]);
    }

    // ------------------------------------------------------------------ assigning

    public function test_a_manager_cannot_assign_people_from_another_team(): void
    {
        $this->signIn('projectManager', team: $this->team);
        $mate = $this->makeUser(team: $this->team);
        $stranger = $this->makeUser(team: $this->other);

        $this->post(route('tasks.store'), $this->payload($this->team, ['assignee_ids' => [$mate->id, $stranger->id]]))
            ->assertSessionHasErrors('assignee_ids');

        $this->assertDatabaseCount('tasks', 0);
        $this->assertDatabaseCount('task_assignee', 0);
    }

    public function test_the_owner_assigns_anybody_and_a_manager_only_their_own_team(): void
    {
        $stranger = $this->makeUser(team: $this->other);

        $this->actingAs($this->makeUser('admin', $this->team));

        $this->post(route('tasks.store'), $this->payload($this->team, ['title' => 'By the owner', 'assignee_ids' => [$stranger->id]]))
            ->assertSessionHasNoErrors();
        $this->assertTrue(Task::query()->where('title', 'By the owner')->firstOrFail()->assignees()->whereKey($stranger->id)->exists());

        $this->actingAs($this->makeUser('projectManager', $this->team));

        $this->post(route('tasks.store'), $this->payload($this->team, ['title' => 'By the manager', 'assignee_ids' => [$stranger->id]]))
            ->assertSessionHasErrors('assignee_ids');
        $this->assertDatabaseMissing('tasks', ['title' => 'By the manager']);
    }

    public function test_a_manager_cannot_add_an_outside_assignee_when_editing_but_keeps_the_ones_already_there(): void
    {
        $manager = $this->signIn('projectManager', team: $this->team);
        $mate = $this->makeUser(team: $this->team);
        $already = $this->makeUser(team: $this->other); // put there by the owner earlier
        $newcomer = $this->makeUser(team: $this->other);
        $task = Task::factory()->create(['team_id' => $this->team->id, 'created_by' => $manager->id]);
        $task->assignees()->attach($already->id);

        $this->put(route('tasks.update', $task), ['assignee_ids' => [$already->id, $newcomer->id]])->assertSessionHasErrors('assignee_ids');
        $this->assertSame([$already->id], $task->assignees()->pluck('users.id')->all());

        $this->put(route('tasks.update', $task), ['assignee_ids' => [$already->id, $mate->id]])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$already->id, $mate->id], $task->assignees()->pluck('users.id')->all());
    }

    // ------------------------------------------------------------------ changing the team

    public function test_a_member_cannot_move_their_task_to_another_team(): void
    {
        $member = $this->signIn(team: $this->team);
        $task = Task::factory()->create(['team_id' => $this->team->id, 'created_by' => $member->id]);

        $this->put(route('tasks.update', $task), ['title' => $task->title, 'team_id' => $this->other->id])->assertForbidden();

        $this->assertSame($this->team->id, $task->fresh()->team_id);
    }

    public function test_sending_the_team_the_task_already_has_is_fine_for_a_manager(): void
    {
        $manager = $this->signIn('projectManager', team: $this->team);
        $task = Task::factory()->create(['team_id' => $this->team->id, 'created_by' => $manager->id]);

        $this->put(route('tasks.update', $task), ['title' => 'Renamed', 'team_id' => $this->team->id])->assertSessionHasNoErrors();

        $this->assertSame('Renamed', $task->fresh()->title);
    }

    public function test_the_owner_cannot_move_a_backlog_task_to_another_team_either(): void
    {
        // Phase 2 made a task's team immutable for everybody, the owner included (TaskTeamGuard: a handoff never
        // cascades to tasks). The old rule let an admin or a project manager move one; the refusal is the rule now.
        $this->actingAs($this->makeUser('admin', $this->team));
        $task = Task::factory()->create(['team_id' => $this->team->id]);

        $this->put(route('tasks.update', $task), ['team_id' => $this->other->id])->assertSessionHas('error');

        $this->assertSame($this->team->id, $task->fresh()->team_id);
    }

    // ------------------------------------------------------------------ sprints

    public function test_a_member_cannot_create_a_task_inside_a_sprint_even_of_their_own_team(): void
    {
        $this->signIn(team: $this->team);
        $sprint = Sprint::factory()->active()->create(['team_id' => $this->team->id]);

        $this->post(route('tasks.store'), $this->payload($this->team, ['sprint_id' => $sprint->id]))->assertForbidden();

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_a_manager_creates_in_the_backlog_when_the_sprint_field_is_empty(): void
    {
        $this->signIn('projectManager', team: $this->team);

        $this->post(route('tasks.store'), $this->payload($this->team, ['sprint_id' => '']))->assertSessionHasNoErrors();

        $this->assertNull(Task::query()->firstOrFail()->sprint_id);
    }

    public function test_admins_and_project_managers_still_create_tasks_inside_a_sprint(): void
    {
        $sprint = Sprint::factory()->active()->create(['team_id' => $this->team->id]);

        foreach (['admin', 'projectManager'] as $role) {
            $this->actingAs($this->makeUser($role, $this->team));

            $this->post(route('tasks.store'), $this->payload($this->team, ['title' => "By {$role}", 'sprint_id' => $sprint->id]))->assertSessionHasNoErrors();

            $this->assertDatabaseHas('tasks', ['title' => "By {$role}", 'sprint_id' => $sprint->id]);
        }
    }

    // ------------------------------------------------------------------ the service enforces the same rules

    public function test_the_service_refuses_what_the_requests_refuse(): void
    {
        $member = $this->makeUser(team: $this->team);
        $stranger = $this->makeUser(team: $this->other);
        $sprint = Sprint::factory()->active()->create(['team_id' => $this->team->id]);
        $service = app(TaskService::class);
        $own = Task::factory()->create(['team_id' => $this->team->id, 'created_by' => $member->id]);

        $attempts = [
            'foreign team' => fn () => $service->create($this->payload($this->other), $member),
            'foreign assignee' => fn () => $service->create($this->payload($this->team, ['assignee_ids' => [$stranger->id]]), $member),
            'sprint' => fn () => $service->create($this->payload($this->team, ['sprint_id' => $sprint->id]), $member),
            'team change' => fn () => $service->update($own, ['team_id' => $this->other->id], $member),
            'assignee on edit' => fn () => $service->update($own, ['assignee_ids' => [$stranger->id]], $member),
        ];

        foreach ($attempts as $label => $attempt) {
            try {
                $attempt();
                $this->fail("{$label} was not refused");
            } catch (TaskScopeException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(1, Task::query()->count());
        $this->assertSame($this->team->id, $own->fresh()->team_id);
        $this->assertSame(0, $own->assignees()->count());
    }

    public function test_the_service_lets_a_manager_work_inside_their_own_team(): void
    {
        $manager = $this->makeUser('projectManager', $this->team);
        $mate = $this->makeUser(team: $this->team);
        $service = app(TaskService::class);

        $task = $service->create($this->payload($this->team, ['assignee_ids' => [$mate->id]]), $manager);
        $renamed = $service->update($task, ['title' => 'Renamed by the manager'], $manager);

        $this->assertSame('Renamed by the manager', $renamed->title);
        $this->assertSame([$mate->id], $renamed->assignees()->pluck('users.id')->all());
    }

    // ------------------------------------------------------------------ lookups

    public function test_a_member_lookup_has_their_team_and_teammates_only(): void
    {
        $member = $this->makeUser(team: $this->team);
        $mate = $this->makeUser(team: $this->team);
        $stranger = $this->makeUser(team: $this->other);
        $lookup = app(TaskLookupService::class);

        $this->assertSame([$this->team->id], $lookup->teams($member)->pluck('id')->all());
        $ids = $lookup->users($member)->pluck('id')->all();
        $this->assertContains($mate->id, $ids);
        $this->assertContains($member->id, $ids);
        $this->assertNotContains($stranger->id, $ids);
    }

    public function test_a_task_page_lookup_keeps_the_people_and_team_already_on_the_task(): void
    {
        $member = $this->makeUser(team: $this->team);
        $already = $this->makeUser(team: $this->other);
        $stranger = $this->makeUser(team: $this->other);
        $task = Task::factory()->create(['team_id' => $this->other->id, 'created_by' => $member->id]);
        $task->assignees()->attach($already->id);
        $lookup = app(TaskLookupService::class);

        $ids = $lookup->users($member, $task, $task->team_id)->pluck('id')->all();
        $this->assertContains($already->id, $ids);
        $this->assertContains($stranger->id, $lookup->users($member, $task, $task->team_id)->pluck('id')->all()); // same team as the task: visible on that page anyway
        $this->assertEqualsCanonicalizing([$this->team->id, $this->other->id], $lookup->teams($member, $task)->pluck('id')->all());
    }

    public function test_the_owner_lookup_is_complete_and_a_manager_sees_their_own_team(): void
    {
        $stranger = $this->makeUser(team: $this->other);
        $lookup = app(TaskLookupService::class);

        $owner = $this->makeUser('admin', $this->team);
        $this->assertEqualsCanonicalizing(Team::query()->pluck('id')->all(), $lookup->teams($owner)->pluck('id')->all());
        $this->assertContains($stranger->id, $lookup->users($owner)->pluck('id')->all());

        $manager = $this->makeUser('projectManager', $this->team);
        $this->assertSame([$this->team->id], $lookup->teams($manager)->pluck('id')->all());
        $this->assertNotContains($stranger->id, $lookup->users($manager)->pluck('id')->all());
    }

    public function test_the_create_page_does_not_list_other_teams_or_their_people_and_hides_the_sprint_picker(): void
    {
        // Sprint planning is technical work: the owner and the technical manager only (TaskTeamGuard::canPlanSprints).
        // An operations manager plans nothing, and sees only their own team and its people.
        $ops = Team::factory()->operations()->create();
        $opsManager = $this->makeUser('operationsManager', $ops);
        $stranger = $this->makeUser(team: $this->team, attributes: ['name' => 'Zed Outsider']);

        $this->actingAs($opsManager)->get(route('tasks.create'))
            ->assertOk()
            ->assertDontSeeText($stranger->name)
            ->assertDontSeeText($this->team->name)
            ->assertDontSee('name="sprint_id"', false);
    }

    public function test_the_create_page_lists_everything_for_the_owner_and_their_own_team_for_a_manager(): void
    {
        $stranger = $this->makeUser(team: $this->other, attributes: ['name' => 'Zed Outsider']);
        $mate = $this->makeUser(team: $this->team, attributes: ['name' => 'Tamer Teammate']);

        $this->signIn('projectManager', $this->team);

        $this->get(route('tasks.create'))
            ->assertOk()
            ->assertSee($mate->name)
            ->assertDontSee($stranger->name)
            ->assertSee('name="sprint_id"', false);

        $this->actingAs($this->makeUser('admin', $this->team));

        $this->get(route('tasks.create'))
            ->assertOk()
            ->assertSee($stranger->name)
            ->assertSeeText($this->other->name)
            ->assertSee('name="sprint_id"', false);
    }

    public function test_the_task_list_filter_and_task_page_do_not_leak_names_of_other_teams(): void
    {
        $member = $this->signIn(team: $this->team);
        $stranger = $this->makeUser(team: $this->other, attributes: ['name' => 'Zed Outsider']);
        $task = Task::factory()->create(['team_id' => $this->team->id, 'created_by' => $member->id]);

        $this->get(route('tasks.index'))->assertOk()->assertDontSeeText($stranger->name);
        $this->get(route('tasks.show', $task))->assertOk()->assertDontSeeText($stranger->name)->assertDontSeeText($this->other->name);
    }

    public function test_the_error_for_a_refused_assignee_does_not_name_anyone(): void
    {
        $this->signIn('projectManager', team: $this->team);
        $stranger = $this->makeUser(team: $this->other, attributes: ['name' => 'Zed Outsider']);

        $response = $this->from(route('tasks.create'))->post(route('tasks.store'), $this->payload($this->team, ['assignee_ids' => [$stranger->id]]));

        $response->assertSessionHasErrors('assignee_ids');
        $this->assertStringNotContainsString($stranger->name, implode(' ', session('errors')->get('assignee_ids')));
    }
}
