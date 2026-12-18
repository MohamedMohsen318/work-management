<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\ReportService;
use App\Services\Reports\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The read-only client role is gone with the customer accounts (part A delivery note), and reports are no longer a
     * privilege: every one of the five roles opens all three, and each report scopes its own rows. The cross-team
     * scoping itself is asserted in ReportScopeTest.
     */
    public function test_all_three_reports_render_for_every_role(): void
    {
        foreach (['outsider', null, 'projectManager', 'admin'] as $state) {
            $this->actingAs($this->makeUser($state));
            foreach (['reports.tickets', 'reports.tasks', 'reports.sprints'] as $route) {
                $this->get(route($route))->assertOk();
            }
        }
    }

    public function test_ticket_kpis_count_created_and_resolved_in_the_period_with_a_delta(): void
    {
        Ticket::factory()->count(3)->create(['created_at' => now()->subDays(2)]);
        Ticket::factory()->resolved()->create(['created_at' => now()->subDays(3), 'resolved_at' => now()->subDay()]);
        Ticket::factory()->count(2)->create(['created_at' => now()->subDays(40)]); // outside, but inside the previous period? (30d window => 31..60)

        $report = app(ReportService::class)->tickets(ReportFilters::fromArray(['date_from' => now()->subDays(29)->toDateString(), 'date_to' => now()->toDateString()]));

        $this->assertSame(4, $report['kpis']['created']['value']);
        $this->assertSame(1, $report['kpis']['resolved']['value']);
        $this->assertSame(25.0, $report['kpis']['resolution_rate']['value']);
        $this->assertSame('+100%', $report['kpis']['created']['delta']);
        $this->assertSame(array_sum($report['created_vs_resolved']['created']), 4);
    }

    public function test_ticket_report_respects_team_and_priority_filters(): void
    {
        $team = Team::factory()->create();
        Ticket::factory()->count(2)->create(['team_id' => $team->id, 'priority' => 'high']);
        Ticket::factory()->create(['priority' => 'low']);

        $report = app(ReportService::class)->tickets(ReportFilters::fromArray(['team_id' => $team->id, 'priority' => 'high']));
        $this->assertSame(2, $report['kpis']['created']['value']);
    }

    public function test_aging_buckets_cover_every_open_ticket(): void
    {
        Ticket::factory()->create(['created_at' => now()->subHours(5)]);
        Ticket::factory()->create(['created_at' => now()->subDays(3)]);
        Ticket::factory()->create(['created_at' => now()->subDays(20)]);
        Ticket::factory()->resolved()->create(['created_at' => now()->subDays(30)]);

        $aging = app(ReportService::class)->tickets(ReportFilters::fromArray([]))['aging'];

        $this->assertSame(3, array_sum(array_column($aging, 'count')));
        $this->assertTrue(end($aging)['danger']);
        $this->assertSame(1, end($aging)['count']);
    }

    public function test_task_report_counts_completion_overdue_and_cycle_time(): void
    {
        Task::factory()->count(2)->status(TaskStatus::Completed)->create(['created_at' => now()->subDays(6), 'completed_at' => now()->subDays(2)]);
        Task::factory()->overdue()->create();
        Task::factory()->create();

        $report = app(ReportService::class)->tasks(ReportFilters::fromArray([]));

        $this->assertSame(4, $report['kpis']['created']['value']);
        $this->assertSame(2, $report['kpis']['completed']['value']);
        $this->assertSame(50.0, $report['kpis']['completion_rate']['value']);
        $this->assertSame(1, $report['kpis']['overdue']['value']);
        $this->assertEqualsWithDelta(4.0, $report['kpis']['cycle_time']['value'], 0.2);
        $this->assertGreaterThan(0, $report['status_distribution']['total']);
    }

    public function test_sprint_report_without_sprints_is_an_empty_state(): void
    {
        $this->signIn();

        $this->get(route('reports.sprints'))->assertOk()->assertSeeText('No sprint found');
    }

    public function test_sprint_report_computes_commitment_completion_carry_over_and_burndown(): void
    {
        $team = Team::factory()->create();
        $previous = Sprint::factory()->completed()->create(['team_id' => $team->id]);
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id, 'start_date' => now()->subDays(6), 'end_date' => now()->addDays(7)]);
        Task::factory()->count(3)->status(TaskStatus::Completed)->create(['team_id' => $team->id, 'sprint_id' => $sprint->id, 'completed_at' => now()->subDay()]);
        Task::factory()->count(1)->status(TaskStatus::InProgress)->create(['team_id' => $team->id, 'sprint_id' => $sprint->id, 'carried_over_from_sprint_id' => $previous->id]);
        Task::factory()->blocked()->create(['team_id' => $team->id, 'sprint_id' => $sprint->id]);

        $report = app(ReportService::class)->sprints(ReportFilters::fromArray(['sprint_id' => $sprint->id]));

        $this->assertSame(5, $report['kpis']['committed']['value']);
        $this->assertSame(3, $report['kpis']['completed']['value']);
        $this->assertSame(60.0, $report['kpis']['completion_rate']['value']);
        $this->assertSame(1, $report['kpis']['blocked']['value']);
        $this->assertSame($previous->id, $report['compare']->id);
        $this->assertSame($sprint->durationInDays(), count($report['burndown']['ideal']));
        $this->assertSame(0.0, (float) end($report['burndown']['ideal']));
        $this->assertSame(2, end($report['burndown']['actual']), 'five committed, three completed => two remaining');
    }

    public function test_a_closed_sprint_forecasts_exactly_what_was_delivered(): void
    {
        $team = Team::factory()->create();
        $sprint = Sprint::factory()->completed()->create(['team_id' => $team->id]);
        Task::factory()->count(2)->status(TaskStatus::Completed)->create(['team_id' => $team->id, 'sprint_id' => $sprint->id]);
        Task::factory()->create(['team_id' => $team->id, 'carried_over_from_sprint_id' => $sprint->id]); // carried out => still committed

        $report = app(ReportService::class)->sprints(ReportFilters::fromArray(['sprint_id' => $sprint->id]));

        $this->assertSame(3, $report['kpis']['committed']['value']);
        $this->assertSame(2, $report['forecast']['done']);
        $this->assertFalse($report['forecast']['on_track']);
    }

    public function test_report_filters_validate_the_date_range(): void
    {
        $this->signIn();

        $this->get(route('reports.tickets', ['date_from' => '2030-02-01', 'date_to' => '2030-01-01']))->assertSessionHasErrors('date_to');
    }

    public function test_csv_export_is_utf8_with_bom_and_respects_filters(): void
    {
        $team = Team::factory()->create();
        $this->signIn('projectManager', $team); // a manager's report holds their own team, so the filter names it
        Ticket::factory()->create(['title' => 'مشكلة في الدفع', 'team_id' => $team->id]);
        Ticket::factory()->create(['title' => 'Other team ticket', 'team_id' => Team::factory()->create()->id]);

        $response = $this->get(route('reports.tickets.export', ['team_id' => $team->id]));

        $response->assertOk()->assertDownload();
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('مشكلة في الدفع', $csv);
        $this->assertStringNotContainsString('Other team ticket', $csv);
        $this->assertStringContainsString('"Ticket ID",Title,Team', $csv);
    }
}
