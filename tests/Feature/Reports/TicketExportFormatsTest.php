<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Models\Team;
use App\Models\Ticket;
use App\Services\Reports\Exports\TicketExportSubject;
use App\Services\Reports\Exports\TicketPdfExporter;
use App\Services\Reports\Exports\TicketXlsxExporter;
use App\Services\Reports\TicketExporter;
use App\Services\Reports\TicketRows;
use App\Services\Reports\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** What the PDF and the Excel file actually hold, and that the CSV reads the same rows. */
class TicketExportFormatsTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->team = Team::factory()->create(['name' => 'Payments']);
        $this->ticket = Ticket::factory()->create(['team_id' => $this->team->id, 'title' => '=1+1', 'description' => '<p>Payment <strong>failed</strong></p>']);
    }

    private function subject(): TicketExportSubject
    {
        return new TicketExportSubject(app(TicketExporter::class)->query(ReportFilters::fromArray(['team_id' => $this->team->id])));
    }

    public function test_the_pdf_holds_the_heading_and_the_ticket_and_is_one_page(): void
    {
        $exporter = new TicketPdfExporter;
        $html = implode('', iterator_to_array($exporter->chunks($this->subject()->query), false));

        $this->assertStringContainsString(e(__('report_export.heading')), $html);
        $this->assertStringContainsString($this->ticket->reference, $html);
        $this->assertStringContainsString('Payment failed', $html);
        $this->assertStringContainsString('Payments', $html);

        $path = tempnam(sys_get_temp_dir(), 'pdf');
        $exporter->write($this->subject(), $path);
        $pdf = (string) file_get_contents($path);
        unlink($path);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('%%EOF', $pdf);
        $this->assertSame(1, preg_match_all('~/Type\s*/Page\b~', $pdf));
    }

    public function test_an_empty_pdf_says_so(): void
    {
        $query = app(TicketExporter::class)->query(ReportFilters::fromArray(['team_id' => Team::factory()->create()->id]));

        $html = implode('', iterator_to_array((new TicketPdfExporter)->chunks($query), false));

        $this->assertStringContainsString(e(__('report_export.empty')), $html);
    }

    public function test_the_xlsx_has_the_declared_columns_and_keeps_a_formula_as_text(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        (new TicketXlsxExporter)->write($this->subject(), $path);

        $rows = [];
        $reader = new Reader;
        $reader->open($path);
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        unlink($path);

        $this->assertCount(2, $rows);
        $this->assertSame(array_values((new TicketRows)->labels()), $rows[0]);
        $this->assertSame(count(TicketRows::COLUMNS), count($rows[1]));
        $this->assertSame([$this->ticket->reference, '=1+1', 'Payments', __('company.general')], array_slice($rows[1], 0, 4));
        // Phase 7 added the kind and the cluster after the company, so the description moved: read its index.
        $this->assertSame('Payment failed', $rows[1][array_search('description', TicketRows::COLUMNS, true)]);
    }

    public function test_the_csv_reads_the_same_rows(): void
    {
        $this->signIn('projectManager', $this->team);

        $csv = $this->get(route('reports.tickets.export', ['team_id' => $this->team->id]))->assertOk()->streamedContent();

        $this->assertStringContainsString($this->ticket->reference, $csv);
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringStartsWith("\xEF\xBB\xBF\"Ticket ID\",Title,Team,Company,Kind,Cluster,Category,Priority,Status,Assignees,Created,Resolved\n", $csv);
        $this->assertStringContainsString(__('company.general'), $csv, 'a general ticket is a labelled cell, never a blank one');
    }
}
