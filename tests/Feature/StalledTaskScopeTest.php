<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LoadsTaskAreaRoutes;
use Tests\TestCase;

/**
 * The stalled tasks page over HTTP: the scope (Task::visibleTo, through TaskService::stalled) must show up in the
 * rendered list, not only in the service. Member = own team, project manager = everything, client = 403 (T-02).
 */
class StalledTaskScopeTest extends TestCase
{
    use LoadsTaskAreaRoutes, RefreshDatabase;

    private Team $team;

    private Team $otherTeam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadTaskAreaRoutes();

        $this->team = Team::factory()->create();
        $this->otherTeam = Team::factory()->create();

        // every task is created by a stranger and has no assignee, so only the team decides who sees it
        $ownSprint = Sprint::factory()->active()->create(['team_id' => $this->team->id]);
        $otherSprint = Sprint::factory()->active()->create(['team_id' => $this->otherTeam->id]);

        $this->stalledTask('Own team stalled one', $ownSprint);
        $this->stalledTask('Own team stalled two', $ownSprint);
        $this->stalledTask('Other team stalled', $otherSprint);
    }

    public function test_a_team_member_opens_the_page_and_sees_only_the_stalled_tasks_of_their_own_team(): void
    {
        $this->actingAs($this->makeUser(team: $this->team));

        $this->get(route('tasks.stalled.index'))
            ->assertOk()
            ->assertSeeText('Own team stalled one')
            ->assertSeeText('Own team stalled two')
            ->assertDontSeeText('Other team stalled');
    }

    public function test_the_owner_sees_the_stalled_tasks_of_every_team(): void
    {
        // Phase 2: the list follows the scope rule, and only the owner is outside it.
        $this->actingAs($this->makeUser('admin', $this->team));

        $this->get(route('tasks.stalled.index'))
            ->assertOk()
            ->assertSeeText('Own team stalled one')
            ->assertSeeText('Own team stalled two')
            ->assertSeeText('Other team stalled');

        $this->actingAs($this->makeUser('projectManager', $this->team));

        $this->get(route('tasks.stalled.index'))
            ->assertOk()
            ->assertSeeText('Own team stalled one')
            ->assertSeeText('Own team stalled two')
            ->assertDontSeeText('Other team stalled');
    }

    public function test_an_operations_member_reads_the_list_inside_their_own_team_only(): void
    {
        // The read-only client role is gone; an operations member of the team reads the list like any staff member and
        // sees nothing from another team.
        $this->actingAs($this->makeUser('outsider', $this->team));

        $this->get(route('tasks.stalled.index'))
            ->assertOk()
            ->assertSeeText('Own team stalled one')
            ->assertDontSeeText('Other team stalled');
    }

    private function stalledTask(string $title, Sprint $sprint): Task
    {
        return Task::factory()->blocked('Waiting for the vendor')->create([
            'title' => $title,
            'team_id' => $sprint->team_id,
            'sprint_id' => $sprint->id,
        ]);
    }
}
