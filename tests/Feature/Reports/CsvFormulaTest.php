<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Models\Company;
use App\Models\Team;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CsvFormulaTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, list<string>> the exported rows keyed by ticket reference */
    private function export(): array
    {
        $csv = $this->get(route('reports.tickets.export'))->assertOk()->streamedContent();
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, substr($csv, 3)); // without the BOM
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $rows[$row[0]] = $row;
        }
        fclose($stream);

        return $rows;
    }

    public function test_cells_that_start_like_a_formula_are_written_as_text(): void
    {
        $this->signIn('admin');
        $titles = ['=1+1', '+1', '-1', '@SUM(A1)', "\tcmd", "\rcmd"];
        $tickets = array_map(fn (string $title) => Ticket::factory()->create(['title' => $title]), $titles);

        $rows = $this->export();

        foreach ($tickets as $i => $ticket) {
            $this->assertSame("'".$titles[$i], $rows[$ticket->reference][1]);
        }
    }

    public function test_team_names_are_covered_and_normal_text_is_unchanged(): void
    {
        $this->signIn('admin');
        $team = Team::factory()->create(['name' => '=Team']);
        $ticket = Ticket::factory()->create(['team_id' => $team->id, 'title' => 'Printer = broken - again @ HQ']);

        $row = $this->export()[$ticket->reference];

        $this->assertSame('Printer = broken - again @ HQ', $row[1]);
        $this->assertSame("'=Team", $row[2]);
    }

    public function test_a_backslash_quote_cannot_start_a_new_cell(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create(['title' => 'x\\",=1+1']);

        $rows = $this->export();
        $row = $rows[$ticket->reference];

        $this->assertSame('x\\",=1+1', $row[1]);
        $this->assertSame(['Ticket ID', 'Title', 'Team', 'Company', 'Kind', 'Cluster', 'Category', 'Priority', 'Status', 'Assignees', 'Created', 'Resolved'], $rows['Ticket ID']);
        $this->assertCount(count($rows['Ticket ID']), $row);
        $this->assertSame(__('company.general'), $row[3]);
        // Phase 7 put Kind and Cluster after Company, so the category moved to index 6.
        $this->assertSame($ticket->category->label(), $row[6]);
    }

    public function test_a_company_name_that_starts_like_a_formula_is_written_as_text(): void
    {
        $this->signIn('admin');
        $company = Company::factory()->create(['name' => '=1+1', 'slug' => 'formula-guard']);
        $linked = Ticket::factory()->create(['company_id' => $company->id]);
        $general = Ticket::factory()->create(['company_id' => null]);
        $rows = $this->export();
        $column = array_search('Company', $rows['Ticket ID'], true);

        $this->assertSame(3, $column);
        $this->assertSame("'=1+1 (#{$company->id})", $rows[$linked->reference][$column]);
        $this->assertSame(__('company.general'), $rows[$general->reference][$column]);
    }
}
