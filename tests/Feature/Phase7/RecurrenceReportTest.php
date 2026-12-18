<?php

declare(strict_types=1);

namespace Tests\Feature\Phase7;

use App\Enums\ClusterScope;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Reports\ReportFilters;
use App\Services\ReportService;
use App\Services\Tech\Tickets\IssueClusterService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The recurrence report (phase 7): the clusters that came back more than once, by company and system-wide. */
class RecurrenceReportTest extends TestCase
{
    use RefreshDatabase;

    private Team $operations;

    private User $owner;

    private Company $acme;

    private Company $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operations = Team::factory()->operations()->create();
        $this->owner = $this->makeUser('owner', $this->operations);
        $this->acme = Company::factory()->create(['name' => 'Acme Co']);
        $this->beta = Company::factory()->create(['name' => 'Beta Ltd']);
    }

    /** @param array<string, mixed> $attributes */
    private function ticket(?Company $company, array $attributes = []): Ticket
    {
        return Ticket::factory()->create($attributes + [
            'team_id' => $this->operations->id,
            'company_id' => $company?->id,
            'created_by' => $this->owner->id,
            'status' => TicketStatus::Open,
        ]);
    }

    private function report(): array
    {
        return app(ReportService::class)->recurrences(
            ReportFilters::between(CarbonImmutable::now()->subDays(29), CarbonImmutable::now()),
            $this->owner,
        );
    }

    public function test_a_company_cluster_with_two_occurrences_is_listed_under_its_company(): void
    {
        $cluster = app(IssueClusterService::class)->create([
            'title' => 'Printer queue stalls every Monday',
            'scope' => ClusterScope::Company,
            'company_id' => $this->acme->id,
        ], $this->owner);

        app(IssueClusterService::class)->attach($this->ticket($this->acme), $cluster, $this->owner);
        app(IssueClusterService::class)->attach($this->ticket($this->acme), $cluster, $this->owner);

        $report = $this->report();

        $this->assertSame(1, $report['total']);
        $this->assertSame([], $report['system']);
        $this->assertSame('Acme Co', $report['by_company'][0]['company']);
        $this->assertSame(2, $report['by_company'][0]['clusters'][0]['occurrences']);
    }

    public function test_a_single_occurrence_cluster_is_not_a_recurrence(): void
    {
        $cluster = app(IssueClusterService::class)->create([
            'title' => 'One-off outage',
            'scope' => ClusterScope::Company,
            'company_id' => $this->acme->id,
        ], $this->owner);

        app(IssueClusterService::class)->attach($this->ticket($this->acme), $cluster, $this->owner);

        $this->assertSame(0, $this->report()['total']);
    }

    public function test_a_system_cluster_hit_two_companies_is_one_line_with_both_tickets(): void
    {
        $cluster = app(IssueClusterService::class)->create([
            'title' => 'Mail gateway down',
            'scope' => ClusterScope::System,
            'company_id' => null,
        ], $this->owner);

        $first = $this->ticket($this->acme);
        $second = $this->ticket($this->beta);

        app(IssueClusterService::class)->attach($first, $cluster, $this->owner);
        app(IssueClusterService::class)->attach($second, $cluster, $this->owner);

        $report = $this->report();

        $this->assertCount(1, $report['system']);
        $this->assertSame('Mail gateway down', $report['system'][0]['title']);
        $this->assertSame(2, $report['system'][0]['companies']);
        $this->assertSame([$first->reference, $second->reference], $report['system'][0]['tickets']);
    }

    public function test_the_page_renders(): void
    {
        $this->actingAs($this->owner)->get(route('reports.recurrences'))->assertOk();
    }
}
