<?php

declare(strict_types=1);

namespace Tests\Feature\Phase7;

use App\Enums\ClusterScope;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\Reports\ReportFilters;
use App\Services\ReportService;
use App\Services\Tech\Tickets\IssueClusterService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The company report (phase 7): tickets per company, open and closed, average resolution, recurrences, updates. */
class CompanyReportTest extends TestCase
{
    use RefreshDatabase;

    private Team $operations;

    private User $owner;

    private Company $acme;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operations = Team::factory()->operations()->create();
        $this->owner = $this->makeUser('owner', $this->operations);
        $this->acme = Company::factory()->create(['name' => 'Acme Co']);
    }

    /** @param array<string, mixed> $attributes */
    private function ticket(array $attributes = []): Ticket
    {
        return Ticket::factory()->create($attributes + [
            'team_id' => $this->operations->id,
            'company_id' => $this->acme->id,
            'created_by' => $this->owner->id,
            'status' => TicketStatus::Open,
        ]);
    }

    private function report(): array
    {
        $f = ReportFilters::between(CarbonImmutable::now()->subDays(29), CarbonImmutable::now());

        return app(ReportService::class)->companies($f, $this->owner);
    }

    public function test_a_company_row_counts_open_and_closed_and_averages_the_resolution_time(): void
    {
        $this->ticket();
        $this->ticket([
            'status' => TicketStatus::Resolved,
            'created_at' => now()->subHours(5),
            'resolved_at' => now()->subHours(3),
        ]);

        $report = $this->report();
        $row = collect($report['rows'])->firstWhere('company_id', $this->acme->id);

        $this->assertNotNull($row);
        $this->assertSame('Acme Co', $row['name']);
        $this->assertSame(1, $row['open']);
        $this->assertSame(1, $row['closed']);
        $this->assertSame(2.0, $row['average_hours']);
        $this->assertSame(1, $report['totals']['companies']);
    }

    public function test_the_general_tickets_are_a_named_row_of_their_own(): void
    {
        $this->ticket(['company_id' => null]);

        $report = $this->report();

        $row = collect($report['rows'])->firstWhere('company_id', null);

        $this->assertNotNull($row);
        $this->assertSame(__('company.general'), $row['name']);
        $this->assertSame(1, $row['open']);
    }

    public function test_recurrences_count_the_clusters_with_more_than_one_occurrence(): void
    {
        $first = $this->ticket();
        $second = $this->ticket();

        $cluster = app(IssueClusterService::class)->create([
            'title' => 'Printer queue stalls every Monday',
            'scope' => ClusterScope::Company,
            'company_id' => $this->acme->id,
        ], $this->owner);

        app(IssueClusterService::class)->attach($first, $cluster, $this->owner);
        app(IssueClusterService::class)->attach($second, $cluster, $this->owner);

        $row = collect($this->report()['rows'])->firstWhere('company_id', $this->acme->id);

        $this->assertSame(1, $row['recurrences']);
    }

    public function test_customer_updates_count_the_customer_visible_comments_of_the_period(): void
    {
        $ticket = $this->ticket();

        TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $this->owner->id, 'visibility' => 'customer', 'body' => 'We are on it.']);
        TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $this->owner->id, 'visibility' => 'internal', 'body' => 'Internal only.']);

        $row = collect($this->report()['rows'])->firstWhere('company_id', $this->acme->id);

        $this->assertSame(1, $row['customer_updates']);
    }

    public function test_the_kind_filter_narrows_the_report_to_the_general_tickets(): void
    {
        $this->ticket();
        $this->ticket(['company_id' => null]);

        $f = ReportFilters::fromArray(['kind' => 'general']);
        $report = app(ReportService::class)->companies($f, $this->owner);

        $this->assertCount(1, $report['rows']);
        $this->assertNull($report['rows'][0]['company_id']);
    }

    public function test_the_page_renders_for_a_manager_and_is_refused_to_nobody_who_may_report(): void
    {
        $manager = $this->makeUser('technicalManager', $this->operations);

        $this->actingAs($manager)->get(route('reports.companies'))->assertOk();
    }
}
