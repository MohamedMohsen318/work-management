<?php

declare(strict_types=1);

namespace Tests\Feature\Companies;

use App\Enums\TicketCategory;
use App\Models\Company;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\Reports\Exports\TicketExportSubject;
use App\Services\Reports\Exports\TicketPdfExporter;
use App\Services\Reports\Exports\TicketXlsxExporter;
use App\Services\Reports\TicketExporter;
use App\Services\Reports\TicketReport;
use App\Services\Reports\TicketRows;
use App\Services\TicketShareService;
use App\Support\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/**
 * The general ticket, end to end (phase 1 of the target architecture): it can be created, listed, filtered, reported,
 * exported and shared, and it is labelled "عام / النظام" everywhere instead of leaving a blank cell.
 */
class TicketWithoutCompanyTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Payment gateway down for everyone',
            'description' => '<p>Nobody can pay.</p>',
            'team_id' => auth()->user()?->team_id ?? Team::factory()->create()->id,
            'category' => TicketCategory::Incident->value,
            'priority' => 'critical',
            'due_date' => now()->addDays(2)->toDateString(),
            'assignee_ids' => [$this->makeUser('operationsMember', auth()->user()?->team)->id],
        ];
    }

    public function test_a_ticket_without_a_company_is_created_as_a_general_ticket(): void
    {
        $this->signInIntake();

        $this->post(route('tickets.store'), $this->payload(['reporter_name' => '  Nour  ']))->assertSessionHasNoErrors();

        $ticket = Ticket::query()->firstOrFail();

        $this->assertNull($ticket->company_id);
        $this->assertSame('Nour', $ticket->reporter_name);
        $this->assertTrue($ticket->isGeneral());
        $this->assertSame('general', DB::table('tickets')->where('id', $ticket->id)->value('kind'));
    }

    public function test_a_ticket_can_be_created_with_a_company_and_moved_back_to_general(): void
    {
        $company = Company::factory()->create(['name' => 'Acme Co']);
        $this->signIn('admin');

        $this->post(route('tickets.store'), $this->payload(['company_id' => $company->id]))->assertSessionHasNoErrors();
        $ticket = Ticket::query()->firstOrFail();

        $this->assertSame($company->id, $ticket->company_id);
        $this->assertSame('company', DB::table('tickets')->where('id', $ticket->id)->value('kind'));

        $this->put(route('tickets.update', $ticket), ['company_id' => ''])->assertSessionHasNoErrors();

        $this->assertNull($ticket->refresh()->company_id);
        $this->assertSame('general', DB::table('tickets')->where('id', $ticket->id)->value('kind'));
    }

    public function test_the_list_labels_a_general_ticket_and_a_company_ticket(): void
    {
        $company = Company::factory()->create(['name' => 'Acme Co']);
        $general = Ticket::factory()->create(['title' => 'General one']);
        Ticket::factory()->create(['title' => 'Company one', 'company_id' => $company->id]);
        $this->signIn('admin');

        $page = $this->get(route('tickets.index'))->assertOk();

        $this->assertSame(2, substr_count($page->getContent(), 'data-company'), 'both rows carry an explicit company cell');
        $page->assertSee(e(__('company.general')), false)->assertSee('Acme Co');
        $this->assertTrue($general->refresh()->isGeneral());
    }

    public function test_the_show_page_labels_the_general_ticket_and_shows_the_reporter(): void
    {
        $ticket = Ticket::factory()->create(['title' => 'General one', 'reporter_name' => 'Nour']);
        $this->signIn('admin');

        $this->get(route('tickets.show', $ticket))->assertOk()
            ->assertSee('data-company', false)
            ->assertSee(e(__('company.general')), false)
            ->assertSee('Nour');
    }

    public function test_the_company_filter_has_a_no_company_entry_that_selects_exactly_the_general_tickets(): void
    {
        $company = Company::factory()->create(['name' => 'Acme Co']);
        Ticket::factory()->create(['title' => 'General one']);
        Ticket::factory()->create(['title' => 'Company one', 'company_id' => $company->id]);
        $this->signIn('admin');

        $response = $this->get(route('tickets.index', ['company' => Ticket::NO_COMPANY_FILTER]))->assertOk();

        $this->assertSame(['General one'], $response->viewData('tickets')->pluck('title')->all());
        $response->assertSee('value="'.Ticket::NO_COMPANY_FILTER.'"', false);
    }

    public function test_the_filter_still_matches_part_of_a_company_name(): void
    {
        $company = Company::factory()->create(['name' => 'Acme Corporation']);
        Ticket::factory()->create(['title' => 'Company one', 'company_id' => $company->id]);
        Ticket::factory()->create(['title' => 'General one']);
        $this->signIn('admin');

        $response = $this->get(route('tickets.index', ['company' => 'acme']))->assertOk();

        $this->assertSame(['Company one'], $response->viewData('tickets')->pluck('title')->all());
    }

    public function test_the_search_covers_the_company_name_and_the_reporter(): void
    {
        $company = Company::factory()->create(['name' => 'Initech Holdings']);
        Ticket::factory()->create(['title' => 'Unrelated title', 'company_id' => $company->id]);
        Ticket::factory()->create(['title' => 'Other title', 'reporter_name' => 'Zeynep Kaya']);
        $this->signIn('admin');

        $this->get(route('tickets.index', ['q' => 'Initech']))->assertOk()->assertSee('Unrelated title');
        $this->get(route('search', ['q' => 'Initech']))->assertOk()->assertSee('Unrelated title');
        $this->get(route('tickets.index', ['q' => 'Zeynep']))->assertOk()->assertSee('Other title');
        $this->get(route('search', ['q' => 'Zeynep']))->assertOk()->assertSee('Other title');
    }

    public function test_the_ticket_report_has_a_labelled_general_bucket(): void
    {
        $company = Company::factory()->create(['name' => 'Acme Co']);
        Ticket::factory()->create(['company_id' => $company->id, 'created_at' => now()->subDay()]);
        Ticket::factory()->create(['created_at' => now()->subDay()]);
        Ticket::factory()->create(['created_at' => now()->subDay()]);

        $report = app(TicketReport::class)->build(ReportFilters::fromArray([
            'date_from' => now()->subDays(7)->toDateString(),
            'date_to' => now()->toDateString(),
        ]));

        $buckets = collect($report['by_company']['items'])->keyBy('name');

        $this->assertSame(3, $report['by_company']['total']);
        $this->assertSame(2, $buckets[__('company.general')]['count']);
        $this->assertSame(1, $buckets['Acme Co']['count']);
    }

    public function test_the_three_exports_carry_the_general_bucket_instead_of_a_blank_cell(): void
    {
        $team = Team::factory()->create(['name' => 'Payments']);
        Ticket::factory()->create(['team_id' => $team->id, 'title' => 'General one']);
        $ticket = Ticket::query()->firstOrFail();

        $rows = new TicketRows;

        // 1. the declared columns, and the CSV cell
        $this->assertContains('company', TicketRows::COLUMNS);
        $this->assertSame('Company', TicketRows::CSV_HEADERS['company']);
        $this->assertSame(__('company.general'), $rows->display($ticket)['company']);
        $this->assertContains(__('company.general'), $rows->csv($ticket), 'the CSV row carries the general bucket');

        $subject = app(TicketExporter::class)->query(ReportFilters::fromArray(['team_id' => $team->id]));

        // 2. the PDF
        $html = implode('', iterator_to_array((new TicketPdfExporter)->chunks($subject), false));
        $this->assertStringContainsString(e(__('company.general')), $html);

        // 3. the Excel file
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        (new TicketXlsxExporter)->write(new TicketExportSubject($subject), $path);

        $cells = [];
        $reader = new Reader;
        $reader->open($path);

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells[] = $row->toArray();
            }
        }

        $reader->close();
        unlink($path);

        $this->assertSame('Company', $cells[0][3]);
        $this->assertSame(__('company.general'), $cells[1][3]);
    }

    public function test_a_general_ticket_can_be_shared_and_its_page_never_shows_the_reporter(): void
    {
        $ticket = Ticket::factory()->create(['title' => 'General one', 'reporter_name' => 'Nour Internal']);
        $ticket = app(TicketShareService::class)->share($ticket, null, 'en');

        $this->get(route('public-ticket', ['token' => $ticket->share_token]))->assertOk()
            ->assertSee('General one')
            ->assertDontSee('Nour Internal');
    }
}
