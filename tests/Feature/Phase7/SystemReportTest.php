<?php

declare(strict_types=1);

namespace Tests\Feature\Phase7;

use App\Enums\ClusterScope;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Tech\Tickets\IssueClusterService;
use App\Services\ReportService;
use App\Services\Reports\ReportFilters;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The system report (phase 7): the general tickets over time, by cluster and by team. */
class SystemReportTest extends TestCase
{
    use RefreshDatabase;

    private Team $operations;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operations = Team::factory()->operations()->create(['name' => 'Operations']);
        $this->owner = $this->makeUser('owner', $this->operations);
    }

    /** @param array<string, mixed> $attributes */
    private function general(array $attributes = []): Ticket
    {
        return Ticket::factory()->create($attributes + [
            'team_id' => $this->operations->id,
            'company_id' => null,
            'created_by' => $this->owner->id,
            'status' => TicketStatus::Open,
        ]);
    }

    private function report(): array
    {
        return app(ReportService::class)->systems(
            ReportFilters::between(CarbonImmutable::now()->subDays(29), CarbonImmutable::now()),
            $this->owner,
        );
    }

    public function test_only_the_general_tickets_are_counted(): void
    {
        $company = Company::factory()->create();
        $this->general();
        Ticket::factory()->create(['team_id' => $this->operations->id, 'company_id' => $company->id]);

        $report = $this->report();

        $this->assertSame(1, $report['total']);
        $this->assertSame(1, array_sum($report['over_time']['counts']));
    }

    public function test_the_teams_are_named_with_their_counts(): void
    {
        $this->general();
        $this->general();

        $report = $this->report();

        $this->assertSame([['team' => 'Operations', 'count' => 2]], $report['by_team']);
    }

    public function test_a_system_cluster_is_one_line_with_its_tickets(): void
    {
        $cluster = app(IssueClusterService::class)->create([
            'title' => 'Mail gateway down',
            'scope' => ClusterScope::System,
            'company_id' => null,
        ], $this->owner);

        $first = $this->general();
        $second = $this->general();

        app(IssueClusterService::class)->attach($first, $cluster, $this->owner);
        app(IssueClusterService::class)->attach($second, $cluster, $this->owner);

        $report = $this->report();

        $this->assertCount(1, $report['by_cluster']);
        $this->assertSame(2, $report['by_cluster'][0]['count']);
        $this->assertSame([$first->reference, $second->reference], $report['by_cluster'][0]['tickets']);
    }

    public function test_the_page_renders(): void
    {
        $this->actingAs($this->owner)->get(route('reports.systems'))->assertOk();
    }
}
