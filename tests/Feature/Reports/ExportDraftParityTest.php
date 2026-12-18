<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TicketStatus;
use App\Models\ReportExport;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\ReportService;
use App\Services\Reports\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Every ticket export holds exactly the rows the report page counts as "created": drafts out, archived in. */
class ExportDraftParityTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->team = Team::factory()->create();
        $this->signIn('projectManager', $this->team); // the manager exports inside their own team

        Ticket::factory()->create(['title' => 'Live ticket one', 'team_id' => $this->team->id]);
        Ticket::factory()->create(['title' => 'Live ticket two', 'team_id' => $this->team->id]);
        Ticket::factory()->create(['title' => 'Archived ticket', 'team_id' => $this->team->id, 'status' => TicketStatus::Archived]);
        Ticket::factory()->create(['title' => 'Secret draft ticket', 'team_id' => $this->team->id, 'status' => TicketStatus::Draft]);
    }

    private function pageCreated(): int
    {
        return app(ReportService::class)->tickets(ReportFilters::fromArray(['team_id' => $this->team->id]))['kpis']['created']['value'];
    }

    public function test_the_csv_leaves_drafts_out_and_matches_the_page_count(): void
    {
        $csv = $this->get(route('reports.tickets.export', ['team_id' => $this->team->id]))->assertOk()->streamedContent();

        $this->assertStringNotContainsString('Secret draft ticket', $csv);
        $this->assertStringContainsString('Archived ticket', $csv);
        $this->assertSame(3, $this->pageCreated());
        foreach (['Live ticket one', 'Live ticket two', 'Archived ticket'] as $title) {
            $this->assertStringContainsString($title, $csv);
        }
    }

    public function test_the_csv_columns_are_unchanged(): void
    {
        $csv = $this->get(route('reports.tickets.export', ['team_id' => $this->team->id]))->assertOk()->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF\"Ticket ID\",Title,Team,Company,Kind,Cluster,Category,Priority,Status,Assignees,Created,Resolved\n", $csv);
    }

    public function test_pdf_and_excel_count_the_same_rows_as_the_page(): void
    {
        foreach (['pdf', 'xlsx'] as $format) {
            $this->get(route('reports.tickets.export.file', ['format' => $format, 'team_id' => $this->team->id]))->assertOk();
        }

        $this->assertSame(
            [$this->pageCreated(), $this->pageCreated()],
            ReportExport::query()->orderBy('id')->pluck('row_count')->map(fn ($n): int => (int) $n)->all(),
        );
    }

    public function test_an_empty_filter_still_downloads_a_file_with_only_the_header(): void
    {
        $other = Team::factory()->create();

        $csv = $this->get(route('reports.tickets.export', ['team_id' => $other->id]))->assertOk()->streamedContent();

        $this->assertSame(1, substr_count(trim($csv), "\n") + 1);
        $this->get(route('reports.tickets.export.file', ['format' => 'xlsx', 'team_id' => $other->id]))->assertOk();
        $this->get(route('reports.tickets.export.file', ['format' => 'pdf', 'team_id' => $other->id]))->assertOk();
    }
}
