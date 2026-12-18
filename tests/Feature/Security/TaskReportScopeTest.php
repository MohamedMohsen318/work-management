<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskReportScopeTest extends TestCase
{
    use RefreshDatabase;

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
