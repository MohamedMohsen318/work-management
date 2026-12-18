<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Sprint;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SprintReportScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_manager_cannot_report_on_another_teams_sprint(): void
    {
        $platform = Team::factory()->technical()->create();
        $elsewhere = Team::factory()->technical()->create();
        $sprint = Sprint::factory()->create(['team_id' => $platform->id]);

        $this->actingAs($this->makeUser('technicalManager', $elsewhere));
        $this->get(route('reports.sprints', ['sprint_id' => $sprint->id]))->assertNotFound();

        $this->actingAs($this->makeUser('owner', null, ['team_id' => null]));

        $report = $this->get(route('reports.sprints', ['sprint_id' => $sprint->id]))->assertOk()->viewData('report');
        $this->assertSame($sprint->id, $report['sprint']?->id);
    }

    public function test_the_default_sprint_is_one_the_reader_may_see(): void
    {
        $platform = Team::factory()->technical()->create();
        $elsewhere = Team::factory()->technical()->create();

        Sprint::factory()->active()->create([
            'team_id' => $platform->id,
            'start_date' => now()->startOfWeek()->toDateString(),
            'end_date' => now()->startOfWeek()->addDays(13)->toDateString(),
        ]);

        $mine = Sprint::factory()->active()->create([
            'team_id' => $elsewhere->id,
            'start_date' => now()->subWeeks(3)->toDateString(),
            'end_date' => now()->subWeeks(2)->toDateString(),
        ]);

        $this->actingAs($this->makeUser('technicalManager', $elsewhere));

        $report = $this->get(route('reports.sprints'))->assertOk()->viewData('report');
        $this->assertSame($mine->id, $report['sprint']?->id);
    }
}
