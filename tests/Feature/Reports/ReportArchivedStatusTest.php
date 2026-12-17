<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** An archived ticket must not break the ticket report, and it keeps its own slice in the status distribution. */
class ReportArchivedStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_archived_ticket_renders_the_report_with_its_own_slice(): void
    {
        $this->signIn('admin');
        $open = Ticket::factory()->create(['created_at' => now()->subDay()]);
        $archived = Ticket::factory()->resolved()->status(TicketStatus::Archived)->create(['created_at' => now()->subDay()]);

        $response = $this->get(route('reports.tickets'))->assertOk();

        $items = collect($response->viewData('report')['status_distribution']['items']);
        $slice = $items->first(fn (array $i): bool => $i['status'] === TicketStatus::Archived);

        $this->assertNotNull($slice, 'archived has its own slice');
        $this->assertSame(1, $slice['value']);
        $this->assertSame(2, $response->viewData('report')['status_distribution']['total']);
        $this->assertSame(TicketStatus::Open, $items->first(fn (array $i): bool => $i['status'] === $open->status)['status']);
        $response->assertSee(TicketStatus::Archived->label());
        $this->assertTrue($archived->status === TicketStatus::Archived);
    }
}
