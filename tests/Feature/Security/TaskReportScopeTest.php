<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The task report follows the same rule as the ticket report: a manager counts their own team's work and the owner
 * counts every team's (security review S2). The controller pins a member's filters to their team; a manager gets no
 * pin, so the report itself has to apply Task::visibleTo or the manager reads every team.
 */
class TaskReportScopeTest extends TestCase
{
    use RefreshDatabase;

    /** A blocked, overdue task of another team: exactly what the "needs attention" table would name. */
    private function blockedTaskIn(Team $team): Task
    {
        return Task::factory()->create([
            'title' => 'Blocked work of the platform team',
            'team_id' => $team->id,
            'status' => TaskStatus::Blocked,
            'due_date' => now()->subDays(2)->toDateString(),
        ]);
    }

    public function test_a_manager_of_another_team_does_not_count_or_name_that_teams_work(): void
    {
        $platform = Team::factory()->technical()->create();
        $elsewhere = Team::factory()->technical()->create();
        $this->blockedTaskIn($platform);

        $this->actingAs($this->makeUser('technicalManager', $elsewhere));

        $page = $this->get(route('reports.tasks'))->assertOk();
        $page->assertDontSee('Blocked work of the platform team');
        $this->assertSame(0, $page->viewData('report')['kpis']['blocked']['value']);

        // The same report still holds the work when the reader is the owner.
        $this->actingAs($this->makeUser('owner', null, ['team_id' => null]));

        $page = $this->get(route('reports.tasks'))->assertOk();
        $page->assertSee('Blocked work of the platform team');
        $this->assertSame(1, $page->viewData('report')['kpis']['blocked']['value']);
    }

    public function test_a_manager_still_counts_their_own_teams_work(): void
    {
        $platform = Team::factory()->technical()->create();
        $this->blockedTaskIn($platform);

        $this->actingAs($this->makeUser('technicalManager', $platform));

        $page = $this->get(route('reports.tasks'))->assertOk();
        $page->assertSee('Blocked work of the platform team');
        $this->assertSame(1, $page->viewData('report')['kpis']['blocked']['value']);
    }

    public function test_a_team_filter_cannot_open_another_teams_work(): void
    {
        $platform = Team::factory()->technical()->create();
        $elsewhere = Team::factory()->technical()->create();
        $this->blockedTaskIn($platform);

        $this->actingAs($this->makeUser('technicalManager', $elsewhere));

        $page = $this->get(route('reports.tasks', ['team_id' => $platform->id]))->assertOk();
        $page->assertDontSee('Blocked work of the platform team');
        $this->assertSame(0, $page->viewData('report')['kpis']['blocked']['value']);
    }
}
