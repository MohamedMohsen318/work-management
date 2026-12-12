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

    public function test_a_project_manager_sees_the_stalled_tasks_of_every_team(): void
    {
        $this->actingAs($this->makeUser('projectManager'));

        $this->get(route('tasks.stalled.index'))
            ->assertOk()
            ->assertSeeText('Own team stalled one')
            ->assertSeeText('Own team stalled two')
            ->assertSeeText('Other team stalled');
    }

    public function test_a_client_gets_403_and_no_task_title_reaches_the_response(): void
    {
        $this->actingAs($this->makeUser('stakeholder', $this->team));

        $this->get(route('tasks.stalled.index'))
            ->assertForbidden()
            ->assertDontSeeText('Own team stalled one')
            ->assertDontSeeText('Own team stalled two')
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
