<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Who sees which sprints and backlog tasks, and who may manage them (permission work items S-1 to S-3).
 * Same pattern as the tasks scope: a member sees their team's items plus the ones they created; a client sees
 * none; out of scope answers 404 (route binding, before any policy), a refused action on a visible sprint is 403.
 */
class SprintScopeTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private Team $other;

    private Sprint $mine;

    private Sprint $theirs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
        $this->other = Team::factory()->create();
        $this->mine = Sprint::factory()->active()->create(['team_id' => $this->team->id, 'name' => 'Alpha sprint']);
        $this->theirs = Sprint::factory()->active()->create(['team_id' => $this->other->id, 'name' => 'Bravo sprint']);
    }

    private function member(?Team $team = null): User
    {
        return $this->makeUser(null, $team ?? $this->team);
    }

    private function manager(): User
    {
        return $this->makeUser('projectManager', $this->team);
    }

    // ---------------------------------------------------------------- the sprint list and details

    public function test_a_member_sees_only_the_sprints_of_their_team_in_the_list_and_the_counters(): void
    {
        $this->actingAs($this->member());

        $response = $this->get(route('sprints.index'))->assertOk();

        $this->assertSame(['Alpha sprint'], $response->viewData('sprints')->pluck('name')->all());
        $this->assertSame(1, $response->viewData('stats')['active']);
        $response->assertSee('Alpha sprint')->assertDontSee('Bravo sprint');
    }

    public function test_the_owner_sees_every_sprint_and_a_manager_their_own_team(): void
    {
        // Phase 2: the scope rule is one rule for everybody but the owner (paper 3.2.1).
        $this->actingAs($this->makeUser('admin', $this->team));
        $owner = $this->get(route('sprints.index'))->assertOk();
        $this->assertSame(2, $owner->viewData('sprints')->total());
        $this->assertSame(2, $owner->viewData('stats')['active']);

        $this->actingAs($this->manager());
        $manager = $this->get(route('sprints.index'))->assertOk();
        $this->assertSame(1, $manager->viewData('sprints')->total());
        $this->assertSame(1, $manager->viewData('stats')['active']);
    }

    public function test_filtering_by_another_team_never_widens_the_scope(): void
    {
        $this->actingAs($this->member());

        $this->assertSame(0, $this->get(route('sprints.index', ['team_id' => $this->other->id]))->assertOk()->viewData('sprints')->total());
    }

    public function test_the_team_filter_of_a_member_offers_only_their_own_team(): void
    {
        $this->actingAs($this->member());

        $this->assertSame([$this->team->id], $this->get(route('sprints.index'))->viewData('teams')->pluck('id')->all());
    }

    public function test_the_blocked_tasks_card_follows_the_same_scope(): void
    {
        $mineTask = Task::factory()->status(TaskStatus::Blocked)->create(['team_id' => $this->team->id, 'sprint_id' => $this->mine->id]);
        $theirTask = Task::factory()->status(TaskStatus::Blocked)->create(['team_id' => $this->other->id, 'sprint_id' => $this->theirs->id]);

        $this->actingAs($this->member());
        $this->assertSame([$mineTask->id], $this->get(route('sprints.index'))->viewData('blocked')->pluck('id')->all());

        $this->actingAs($this->manager());
        $this->assertSame([$mineTask->id], $this->get(route('sprints.index'))->viewData('blocked')->pluck('id')->all());

        $this->actingAs($this->makeUser('admin', $this->team));
        $this->assertEqualsCanonicalizing([$mineTask->id, $theirTask->id], $this->get(route('sprints.index'))->viewData('blocked')->pluck('id')->all());
    }

    public function test_a_member_opens_the_sprint_of_their_team_but_not_another_teams_sprint(): void
    {
        $this->actingAs($this->member());

        $this->get(route('sprints.show', $this->mine))->assertOk();
        $this->get(route('sprints.show', $this->theirs))->assertNotFound();
    }

    public function test_a_hidden_sprint_answers_like_one_that_does_not_exist(): void
    {
        $this->actingAs($this->member());

        $hidden = $this->get(route('sprints.show', $this->theirs));
        $missing = $this->get(route('sprints.show', 999999));

        $this->assertSame($missing->getStatusCode(), $hidden->getStatusCode());
        $hidden->assertDontSee('Bravo sprint');
    }

    public function test_a_sprint_a_member_created_stays_visible_even_from_another_team(): void
    {
        $member = $this->member();
        $created = Sprint::factory()->create(['team_id' => $this->other->id, 'created_by' => $member->id, 'name' => 'Made by me']);
        $this->actingAs($member);

        $this->get(route('sprints.show', $created))->assertOk();
        $this->assertContains('Made by me', $this->get(route('sprints.index'))->viewData('sprints')->pluck('name')->all());
    }

    public function test_the_sprint_page_lists_only_the_tasks_the_member_may_see(): void
    {
        $member = $this->member();
        Task::factory()->create(['team_id' => $this->team->id, 'sprint_id' => $this->mine->id, 'title' => 'Own team task']);
        Task::factory()->create(['team_id' => $this->other->id, 'sprint_id' => $this->mine->id, 'title' => 'Foreign task']);
        Task::factory()->create(['team_id' => $this->other->id, 'sprint_id' => $this->mine->id, 'title' => 'Foreign but assigned to me'])->assignees()->attach($member->id);
        Task::factory()->create(['team_id' => $this->other->id, 'sprint_id' => $this->mine->id, 'title' => 'Foreign but made by me', 'created_by' => $member->id]);

        $this->actingAs($member);
        $titles = $this->get(route('sprints.show', $this->mine))->assertOk()->viewData('overview')['tasks']->pluck('title')->all();

        $this->assertEqualsCanonicalizing(['Own team task', 'Foreign but assigned to me', 'Foreign but made by me'], $titles);

        // the manager's scope is their own team too, so the foreign rows stay out of it; the owner sees all four
        $this->actingAs($this->manager());
        $this->assertCount(1, $this->get(route('sprints.show', $this->mine))->viewData('overview')['tasks']);

        $this->actingAs($this->makeUser('admin', $this->team));
        $this->assertCount(4, $this->get(route('sprints.show', $this->mine))->viewData('overview')['tasks']);
    }

    // ---------------------------------------------------------------- clients

    // test_a_client_gets_403_on_the_sprint_list_and_the_backlog_and_404_on_a_sprint and
    // test_search_offers_no_sprints_to_a_client went with the read-only client role. An operations member is staff and
    // reads the sprint list and the search like anybody else, inside their own team's scope (asserted above and in
    // test_a_member_opens_the_sprint_of_their_team_but_not_another_teams_sprint); what they may not do is manage a
    // sprint, which test_managing_a_sprint_is_403_for_its_team_and_404_for_other_teams asserts for them.

    // ---------------------------------------------------------------- the backlog

    public function test_a_member_sees_only_the_backlog_tasks_they_may_see_and_counts_only_those(): void
    {
        $member = $this->member();
        Task::factory()->create(['team_id' => $this->team->id, 'title' => 'Our backlog task']);
        Task::factory()->create(['team_id' => $this->other->id, 'title' => 'Their backlog task']);
        Task::factory()->create(['team_id' => $this->other->id, 'title' => 'Assigned to me'])->assignees()->attach($member->id);
        Task::factory()->create(['team_id' => $this->other->id, 'title' => 'Made by me', 'created_by' => $member->id]);

        $this->actingAs($member);
        $response = $this->get(route('backlog.index'))->assertOk();

        $this->assertEqualsCanonicalizing(['Our backlog task', 'Assigned to me', 'Made by me'], $response->viewData('tasks')->pluck('title')->all());
        $this->assertSame(3, $response->viewData('stats')['total']);
        $response->assertDontSee('Their backlog task');

        // a manager's backlog is their own team's; the owner's is the whole board
        $this->actingAs($this->manager());
        $manager = $this->get(route('backlog.index'))->assertOk();
        $this->assertSame(1, $manager->viewData('tasks')->total());
        $this->assertSame(1, $manager->viewData('stats')['total']);

        $this->actingAs($this->makeUser('admin', $this->team));
        $all = $this->get(route('backlog.index'))->assertOk();
        $this->assertSame(4, $all->viewData('tasks')->total());
        $this->assertSame(4, $all->viewData('stats')['total']);
    }

    public function test_only_managers_are_offered_sprints_to_move_backlog_tasks_into(): void
    {
        $this->actingAs($this->member());
        $this->assertCount(0, $this->get(route('backlog.index'))->viewData('sprints'));

        // the sprints a manager may move a task into are the ones of their own team
        $this->actingAs($this->manager());
        $this->assertCount(1, $this->get(route('backlog.index'))->viewData('sprints'));
    }

    // ---------------------------------------------------------------- managing sprints

    public function test_managing_a_sprint_is_403_for_its_team_and_404_for_other_teams(): void
    {
        $planned = Sprint::factory()->create(['team_id' => $this->team->id, 'start_date' => '2031-01-05', 'end_date' => '2031-01-18']);

        $actions = [
            ['get', route('sprints.edit', $planned), []],
            ['put', route('sprints.update', $planned), []],
            ['post', route('sprints.activate', $planned), []],
            ['post', route('sprints.complete', $planned), ['mode' => 'backlog']],
            ['post', route('sprints.cancel', $planned), []],
        ];

        foreach ($actions as [$method, $url, $payload]) {
            $this->actingAs($this->member());
            $this->call($method, $url, $payload)->assertForbidden();

            $this->actingAs($this->member($this->other));
            $this->call($method, $url, $payload)->assertNotFound();

            // an operations member of the sprint's team is inside the scope, so the answer is 403 and not 404
            $this->actingAs($this->makeUser('outsider', $this->team));
            $this->call($method, $url, $payload)->assertForbidden();
        }

        $this->assertSame('planned', $planned->fresh()->status->value);
    }

    public function test_a_manager_manages_their_own_teams_sprints_and_the_owner_any(): void
    {
        // Phase 2: sprint planning is technical work inside the technical manager's own team; the owner keeps every power.
        $this->actingAs($this->manager());
        $this->get(route('sprints.edit', $this->mine))->assertOk();
        $this->get(route('sprints.show', $this->theirs))->assertNotFound();

        $this->actingAs($this->makeUser('admin', $this->team));
        $this->get(route('sprints.edit', $this->theirs))->assertOk();
        $this->get(route('sprints.show', $this->theirs))->assertOk();
    }
}
