<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Services\Operations\Work\TaskInsightService;
use App\Services\Operations\Work\TaskStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LoadsTaskAreaRoutes;
use Tests\Support\QaWorld;
use Tests\TestCase;

/**
 * Who sees which task (the role rules in docs/architecture.md, T-01 / T-02 / T-06), beyond the one-request-per-role matrix:
 * the rule must hold on the QUERY (lists, counters, cards), not only on the detail page.
 * Out of scope = 404, visible but not allowed = 403, clients = no tasks at all.
 */
class TaskVisibilityTest extends TestCase
{
    use LoadsTaskAreaRoutes, RefreshDatabase;

    private QaWorld $world;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadTaskAreaRoutes();
        $this->world = QaWorld::build();
    }

    // ------------------------------------------------------------ the rule itself

    public function test_the_scope_and_the_single_task_check_always_agree(): void
    {
        $other = Task::factory()->create(['team_id' => $this->world->otherTeam->id]);
        $mine = Task::factory()->create(['team_id' => $this->world->otherTeam->id, 'created_by' => $this->world->teammate->id]);

        foreach (QaWorld::ROLES as $role) {
            $user = $this->world->actor($role);
            $visible = Task::query()->visibleTo($user)->pluck('id')->all();

            foreach ([$this->world->task, $other, $mine] as $task) {
                $this->assertSame(
                    in_array($task->id, $visible, true),
                    $task->canBeSeenBy($user),
                    "{$role} on {$task->reference}: scope and canBeSeenBy disagree",
                );
            }
        }
    }

    public function test_members_see_their_team_plus_what_they_created_or_are_assigned_to_and_nothing_else(): void
    {
        $w = $this->world;
        $foreign = Task::factory()->create(['team_id' => $w->otherTeam->id]);
        $createdElsewhere = Task::factory()->create(['team_id' => $w->otherTeam->id, 'created_by' => $w->teammate->id]);
        $assignedElsewhere = Task::factory()->create(['team_id' => $w->otherTeam->id]);
        $assignedElsewhere->assignees()->attach($w->teammate->id);

        $ids = Task::query()->visibleTo($w->teammate)->pluck('id')->all();

        $this->assertContains($w->task->id, $ids);              // same team
        $this->assertContains($createdElsewhere->id, $ids);     // creator
        $this->assertContains($assignedElsewhere->id, $ids);    // assignee
        $this->assertNotContains($foreign->id, $ids);           // nothing else
    }

    public function test_following_a_ticket_gives_no_access_to_its_tasks(): void
    {
        $w = $this->world; // $w->follower follows $w->ticket (other team); tasks have no followers (Y-1)
        $w->task->forceFill(['ticket_id' => $w->ticket->id])->save();

        $this->assertFalse($w->task->fresh()->canBeSeenBy($w->follower));
        $this->actingAs($w->follower)->get(route('tasks.show', $w->task))->assertNotFound();
    }

    public function test_the_owner_sees_every_task_and_a_manager_only_their_own_team(): void
    {
        // Phase 2: one scope rule for everybody but the owner.
        $foreign = Task::factory()->create(['team_id' => $this->world->otherTeam->id]);

        $this->assertContains($foreign->id, Task::query()->visibleTo($this->world->admin)->pluck('id')->all());
        $this->assertNotContains($foreign->id, Task::query()->visibleTo($this->world->pm)->pluck('id')->all());
    }

    // ----------------------------------------------------------------- the list

    public function test_the_list_shows_only_visible_tasks_and_leaks_nothing_about_the_others(): void
    {
        $w = $this->world;
        $w->task->update(['title' => 'Visible team task']);
        Task::factory()->create(['title' => 'Secret foreign task', 'team_id' => $w->otherTeam->id]);

        $this->actingAs($w->teammate)->get(route('tasks.index'))->assertOk()
            ->assertSeeText('Visible team task')->assertDontSeeText('Secret foreign task');

        $this->actingAs($w->outsider)->get(route('tasks.index'))->assertOk()
            ->assertSeeText('Secret foreign task')->assertDontSeeText('Visible team task');

        // a manager's list is their own team's, exactly like everybody else's
        $this->actingAs($w->pm)->get(route('tasks.index'))->assertOk()
            ->assertSeeText('Visible team task')->assertDontSeeText('Secret foreign task');

        $this->actingAs($w->admin)->get(route('tasks.index'))->assertOk()
            ->assertSeeText('Visible team task')->assertSeeText('Secret foreign task');
    }

    public function test_the_filters_cannot_be_used_to_reach_another_teams_tasks(): void
    {
        $w = $this->world;
        Task::factory()->create(['title' => 'Secret foreign task', 'team_id' => $w->otherTeam->id]);

        $this->actingAs($w->teammate)
            ->get(route('tasks.index', ['team_id' => $w->otherTeam->id, 'q' => 'Secret']))
            ->assertOk()->assertDontSeeText('Secret foreign task');
    }

    public function test_the_header_counters_count_only_visible_tasks(): void
    {
        $w = $this->world;
        Task::query()->delete();
        Task::factory()->count(2)->create(['team_id' => $w->team->id, 'status' => TaskStatus::InProgress]);
        Task::factory()->count(5)->create(['team_id' => $w->otherTeam->id, 'status' => TaskStatus::InProgress]);

        $this->actingAs($w->teammate)->get(route('tasks.index'))->assertOk();
        $this->assertSame(2, $this->app->make(TaskStatsService::class)->for($w->teammate)['active']['value']);
        $this->assertSame(2, $this->app->make(TaskStatsService::class)->for($w->pm)['active']['value']);
        $this->assertSame(7, $this->app->make(TaskStatsService::class)->for($w->admin)['active']['value']);
        // an operations member counts their own team's five; a member of a third team counts nothing
        $this->assertSame(5, $this->app->make(TaskStatsService::class)->for($w->outsider)['active']['value']);
        $this->assertSame(0, $this->app->make(TaskStatsService::class)->for($this->makeUser(null, Team::factory()->create()))['active']['value']);
    }

    // ---------------------------------------------------- 404 outside, 403 inside

    public function test_every_task_url_answers_404_outside_the_scope_without_changing_anything(): void
    {
        $w = $this->world;
        $before = $w->task->fresh()->only(['title', 'status', 'sprint_id']);

        foreach (['outsider', 'follower', 'outsider', 'follower'] as $role) {
            $this->actingAs($w->actor($role));

            foreach ([
                $this->get(route('tasks.show', $w->task)),
                $this->put(route('tasks.update', $w->task), ['title' => 'Hijacked']),
                $this->delete(route('tasks.destroy', $w->task)),
                $this->post(route('tasks.complete', $w->task)),
                $this->post(route('tasks.comments.store', $w->task), ['body' => 'hello']),
                $this->post(route('tasks.reminders.store', $w->task), []),
                $this->post(route('tasks.checklist.store', $w->task), ['title' => 'x']),
                $this->post(route('tasks.attachments.store', $w->task), []),
                $this->post(route('tasks.links.store', $w->task), []),
                $this->patch(route('checklist.update', $w->item), ['is_done' => '1']),
                $this->delete(route('checklist.destroy', $w->item)),
            ] as $response) {
                $response->assertNotFound();
                $this->assertStringNotContainsString($w->task->title, (string) $response->getContent(), "{$role}: the 404 page must not mention the task");
            }
        }

        $this->assertSame($before, $w->task->fresh()->only(['title', 'status', 'sprint_id']));
        $this->assertFalse($w->item->fresh()->is_done);
        $this->assertDatabaseHas('checklist_items', ['id' => $w->item->id]);
        $this->assertNull($w->task->fresh()->deleted_at);
    }

    public function test_a_visible_task_answers_403_for_what_the_person_may_not_do(): void
    {
        $w = $this->world; // the teammate sees the task (same team) but did not create it and is not assigned
        $this->actingAs($w->teammate);

        $this->get(route('tasks.show', $w->task))->assertOk();
        $this->put(route('tasks.update', $w->task), ['title' => 'x'])->assertForbidden();
        $this->delete(route('tasks.destroy', $w->task))->assertForbidden();
        $this->post(route('tasks.complete', $w->task))->assertForbidden();
        $this->patch(route('checklist.update', $w->item), ['is_done' => '1'])->assertForbidden();
        $this->delete(route('checklist.destroy', $w->item))->assertForbidden();
        $this->post(route('tasks.comments.store', $w->task), ['body' => 'I can comment'])->assertSessionHasNoErrors()->assertRedirect();
    }

    // ------------------------------------------------------------------- clients

    // test_clients_get_403_on_the_task_pages_and_404_on_any_task_even_their_own went with the read-only client role:
    // an operations member is staff now and reads the task area like anybody else. What keeps them out of other
    // teams' tasks is the scope rule, which test_every_task_url_answers_404_outside_the_scope_without_changing_anything
    // asserts for both operations personas, and what keeps them out of planning is the manager rule
    // (test_members_and_the_operations_team_cannot_manage_sprints, TaskTeamScopeTest).

    // ------------------------------------------------- T-06: sprint_id for managers

    public function test_an_assignee_cannot_move_their_task_to_a_sprint_or_edit_it(): void
    {
        // Phase 2: a member completes what is assigned to them; editing the task, sprint included, is the manager's.
        $w = $this->world;
        $this->actingAs($w->assignee);

        $this->put(route('tasks.update', $w->task), ['title' => $w->task->title, 'sprint_id' => $w->sprint->id])->assertForbidden();
        $this->assertNull($w->task->fresh()->sprint_id);

        $this->put(route('tasks.update', $w->task), ['title' => 'Renamed by the assignee', 'priority' => 'high'])->assertForbidden();
        $this->assertNotSame('Renamed by the assignee', $w->task->fresh()->title);
    }

    public function test_an_assignee_cannot_pull_their_task_out_of_its_sprint_either(): void
    {
        $w = $this->world;
        $w->task->forceFill(['sprint_id' => $w->sprint->id])->save();
        $this->actingAs($w->assignee);

        $this->put(route('tasks.update', $w->task), ['sprint_id' => ''])->assertForbidden();
        $this->assertSame($w->sprint->id, $w->task->fresh()->sprint_id);
    }

    public function test_sending_the_sprint_the_task_already_has_is_allowed_and_editing_other_fields_keeps_the_sprint(): void
    {
        $w = $this->world;
        $w->task->forceFill(['sprint_id' => $w->sprint->id])->save();
        $this->actingAs($w->pm); // editing a task is the manager's move

        // the edit form re-submits the current sprint
        $this->put(route('tasks.update', $w->task), ['title' => 'Same sprint', 'sprint_id' => $w->sprint->id])->assertSessionHasNoErrors();
        // a request without sprint_id must not clear it (it used to move the task to the backlog silently)
        $this->put(route('tasks.update', $w->task), ['title' => 'No sprint field'])->assertSessionHasNoErrors();

        $task = $w->task->fresh();
        $this->assertSame('No sprint field', $task->title);
        $this->assertSame($w->sprint->id, $task->sprint_id);
    }

    public function test_managers_can_still_move_tasks_between_sprints_and_back_to_the_backlog(): void
    {
        $w = $this->world;
        $this->actingAs($w->pm);

        $this->put(route('tasks.update', $w->task), ['sprint_id' => $w->sprint->id])->assertSessionHasNoErrors();
        $this->assertSame($w->sprint->id, $w->task->fresh()->sprint_id);

        $this->put(route('tasks.update', $w->task), ['sprint_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($w->task->fresh()->sprint_id);
    }

    public function test_the_task_page_does_not_offer_the_sprint_select_to_people_who_cannot_use_it(): void
    {
        $w = $this->world;

        $this->actingAs($w->assignee)->get(route('tasks.show', $w->task))->assertOk()
            ->assertSee('<select name="sprint_id" id="sprint_id" class="input" disabled>', false);

        $page = $this->actingAs($w->pm)->get(route('tasks.show', $w->task))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<select name="sprint_id" id="sprint_id" class="input"\s*>/', $page);
    }

    // -------------------------------------------------------------- the cards

    public function test_the_widgets_count_only_what_the_viewer_may_see(): void
    {
        $w = $this->world;
        Task::query()->delete();
        $mine = Task::factory()->create(['team_id' => $w->team->id, 'sprint_id' => null, 'priority' => 'critical', 'status' => TaskStatus::ToDo]);
        Task::factory()->count(3)->create(['team_id' => $w->otherTeam->id, 'sprint_id' => null, 'priority' => 'critical', 'status' => TaskStatus::ToDo, 'due_date' => now()->subDays(2)->toDateString()]);
        $mine->assignees()->attach($w->assignee->id);

        $insights = app(TaskInsightService::class);

        $this->assertSame(1, $insights->forViewer($w->teammate)->backlogCard()['total']);
        $this->assertSame(1, $insights->forViewer($w->pm)->backlogCard()['total']);
        $this->assertSame(1, $insights->forViewer($w->teammate)->health()['total']);
        $this->assertSame(4, $insights->forViewer($w->admin)->health()['total']);

        $rows = $insights->forViewer($w->teammate)->workload()['rows'];
        $this->assertSame([$w->assignee->id], $rows->pluck('user_id')->all());
        $this->assertSame(0, $insights->forViewer($w->teammate)->workload()['unassigned']);
        $this->assertSame(0, $insights->forViewer($w->pm)->workload()['unassigned']);
        $this->assertSame(3, $insights->forViewer($w->admin)->workload()['unassigned']);
    }

    public function test_the_workload_page_hides_other_teams_people_from_a_member(): void
    {
        $w = $this->world;
        $stranger = User::factory()->create(['team_id' => $w->otherTeam->id, 'name' => 'Stranger Elsewhere']);
        $task = Task::factory()->create(['team_id' => $w->otherTeam->id, 'status' => TaskStatus::InProgress]);
        $task->assignees()->attach($stranger->id);
        $w->task->assignees()->sync([$w->assignee->id]);
        $w->assignee->update(['name' => 'Teammate Visible']);

        $this->actingAs($w->teammate)->get(route('tasks.workload'))->assertOk()
            ->assertSeeText('Teammate Visible')->assertDontSeeText('Stranger Elsewhere');

        $this->actingAs($w->pm)->get(route('tasks.workload'))->assertOk()->assertDontSeeText('Stranger Elsewhere');
        $this->actingAs($w->admin)->get(route('tasks.workload'))->assertOk()->assertSeeText('Stranger Elsewhere');
    }

    public function test_a_stalled_list_only_shows_visible_tasks(): void
    {
        $w = $this->world;
        $sprint = Sprint::factory()->active()->create(['team_id' => $w->otherTeam->id]);
        Task::factory()->blocked('hidden reason')->create(['title' => 'Foreign stalled', 'team_id' => $w->otherTeam->id, 'sprint_id' => $sprint->id]);

        $this->actingAs($w->teammate)->get(route('tasks.stalled.index'))->assertOk()->assertDontSeeText('Foreign stalled');
        $this->actingAs($w->pm)->get(route('tasks.stalled.index'))->assertOk()->assertDontSeeText('Foreign stalled');
        $this->actingAs($w->admin)->get(route('tasks.stalled.index'))->assertOk()->assertSeeText('Foreign stalled');
    }
}
