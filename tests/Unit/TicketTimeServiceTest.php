<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketTimeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TicketTimeServiceTest extends TestCase
{
    use RefreshDatabase;

    /** @param list<array{0: TicketStatus, 1: int}> $timeline status + minutes after $start */
    private function ticket(Carbon $start, array $timeline, ?int $resolvedAfterMinutes = null): Ticket
    {
        $ticket = Ticket::factory()->create(['created_at' => $start]);
        $previous = null;

        foreach ($timeline as [$status, $minutes]) {
            $ticket->activities()->create(['action' => 'status_changed', 'from_status' => $previous?->value, 'to_status' => $status->value, 'to_workflow_owner' => $status->workflowOwner()?->value, 'created_at' => $start->copy()->addMinutes($minutes)]);
            $previous = $status;
        }

        if ($resolvedAfterMinutes !== null) {
            $ticket->forceFill(['resolved_at' => $start->copy()->addMinutes($resolvedAfterMinutes)])->save();
        }

        return $ticket->load('activities');
    }

    public function test_time_is_attributed_to_the_party_holding_the_ticket(): void
    {
        $start = Carbon::parse('2030-01-01 10:00');
        $ticket = $this->ticket($start, [
            [TicketStatus::Open, 0], [TicketStatus::InProgress, 120], [TicketStatus::WaitingForCustomerResponse, 360],
            [TicketStatus::WaitingForOperations, 1095], [TicketStatus::Resolved, 2415],
        ], 2415);

        $seconds = app(TicketTimeService::class)->breakdown($ticket);

        $this->assertSame(4 * 3600, $seconds['tech']);
        $this->assertSame(24 * 3600, $seconds['operations']);
        $this->assertSame((12 * 60 + 15) * 60, $seconds['customer']);
    }

    public function test_the_open_interval_of_an_unresolved_ticket_keeps_running(): void
    {
        $start = now()->subHours(10);
        $ticket = $this->ticket($start, [[TicketStatus::Open, 0], [TicketStatus::InProgress, 120]]);

        $seconds = app(TicketTimeService::class)->breakdown($ticket);

        $this->assertSame(2 * 3600, $seconds['operations']);
        $this->assertEqualsWithDelta(8 * 3600, $seconds['tech'], 5);
    }

    public function test_on_hold_time_is_not_counted_for_anyone(): void
    {
        $start = Carbon::parse('2030-01-01 10:00');
        $ticket = $this->ticket($start, [[TicketStatus::InProgress, 0], [TicketStatus::OnHold, 60], [TicketStatus::InProgress, 600], [TicketStatus::Resolved, 660]], 660);

        $seconds = app(TicketTimeService::class)->breakdown($ticket);

        $this->assertSame(2 * 3600, $seconds['tech'], '1h before the hold + 1h after it');
        $this->assertSame(0, $seconds['customer'] + $seconds['operations']);
    }

    public function test_a_ticket_without_history_has_no_time(): void
    {
        $this->assertSame(['tech' => 0, 'operations' => 0, 'customer' => 0], app(TicketTimeService::class)->breakdown(Ticket::factory()->create()));
    }
}
