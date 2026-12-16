<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Carbon\Carbon;

/** <x-tickets.countdown>: the time left to a ticket deadline, refreshed in the browser. */
class TicketsCountdownTest extends ComponentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-11 15:30:00'));
    }

    private function ticket(?string $due, TicketStatus $status = TicketStatus::Open): Ticket
    {
        $ticket = new Ticket;
        $ticket->forceFill(['due_date' => $due === null ? null : Carbon::parse($due), 'status' => $status]);

        return $ticket;
    }

    private function show(Ticket ...$tickets): string
    {
        $tags = implode('', array_map(static fn (int $i): string => '<x-tickets.countdown :ticket="$t'.$i.'" />', array_keys($tickets)));
        $data = [];

        foreach ($tickets as $i => $ticket) {
            $data['t'.$i] = $ticket;
        }

        return $this->render($tags.'@stack(\'scripts\')', $data);
    }

    public function test_an_open_ticket_with_a_time_counts_to_that_moment(): void
    {
        $html = $this->show($this->ticket('2026-12-12 09:00:00'));

        $this->assertStringContainsString('data-countdown', $html);
        $this->assertStringContainsString('data-due="'.Carbon::parse('2026-12-12 09:00:00')->toIso8601String().'"', $html);
        $this->assertStringContainsString('data-date-only="0"', $html);
        $this->assertStringContainsString('data-state="soon"', $html);
    }

    public function test_a_date_only_deadline_lasts_until_the_end_of_that_day(): void
    {
        $html = $this->show($this->ticket('2026-12-12'));

        $this->assertStringContainsString('data-date-only="1"', $html);
        $this->assertStringContainsString('data-due="'.Carbon::parse('2026-12-13 00:00:00')->toIso8601String().'"', $html);
    }

    public function test_the_state_follows_the_deadline(): void
    {
        $this->assertStringContainsString('data-state="overdue"', $this->show($this->ticket('2026-12-10 09:00:00')));
        $this->assertStringContainsString('data-state="on_time"', $this->show($this->ticket('2027-01-30 09:00:00')));
        $this->assertStringContainsString('text-red-600', $this->show($this->ticket('2026-12-10 09:00:00')));
        $this->assertStringContainsString('text-green-700', $this->show($this->ticket('2027-01-30 09:00:00')));
    }

    public function test_nothing_prints_without_a_deadline_or_for_closed_and_draft_tickets(): void
    {
        foreach ([$this->ticket(null), $this->ticket('2026-12-12 09:00:00', TicketStatus::Resolved), $this->ticket('2026-12-12 09:00:00', TicketStatus::Draft)] as $ticket) {
            $this->assertStringNotContainsString('data-countdown', $this->show($ticket));
        }
    }

    public function test_the_script_is_pushed_once_however_many_countdowns_a_page_has(): void
    {
        $html = $this->show($this->ticket('2026-12-12 09:00:00'), $this->ticket('2026-12-14 09:00:00'));

        $this->assertSame(2, substr_count($html, 'data-countdown data-due='));
        $this->assertSame(1, substr_count($html, 'setInterval('));
    }

    public function test_the_script_carries_the_translated_labels(): void
    {
        $html = $this->show($this->ticket('2026-12-12 09:00:00'));

        $this->assertStringContainsString(__('ticket_countdown.left'), $html, 'the left label is handed to the script');
    }

    public function test_extra_classes_are_merged(): void
    {
        $html = $this->render('<x-tickets.countdown :ticket="$t" class="text-xs" />', ['t' => $this->ticket('2026-12-12 09:00:00')]);

        $this->assertStringContainsString('text-xs', $html);
    }
}
