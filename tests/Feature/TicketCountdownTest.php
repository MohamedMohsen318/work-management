<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketInsightService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tickets backlog item 4: the deadline countdown. Display only: the numbers come from the same rule as the health card. */
class TicketCountdownTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-11 15:30:00'));
    }

    private function countdown(Ticket $ticket)
    {
        return $this->blade('<x-tickets.countdown :ticket="$ticket" />@stack(\'scripts\')', ['ticket' => $ticket]);
    }

    public function test_a_deadline_with_a_time_counts_down_to_that_moment(): void
    {
        $ticket = Ticket::factory()->create(['due_date' => '2026-12-12 09:00:00']);

        $this->countdown($ticket)
            ->assertSee('data-countdown', false)
            ->assertSee('data-due="'.Carbon::parse('2026-12-12 09:00:00')->toIso8601String().'"', false)
            ->assertSee('data-date-only="0"', false)
            ->assertSee('data-state="soon"', false);
    }

    public function test_a_date_only_deadline_counts_down_to_the_end_of_that_day(): void
    {
        $ticket = Ticket::factory()->create(['due_date' => '2026-12-11']);

        $this->countdown($ticket)
            ->assertSee('data-due="'.Carbon::parse('2026-12-12 00:00:00')->toIso8601String().'"', false)
            ->assertSee('data-date-only="1"', false)
            ->assertSee('data-state="soon"', false);
    }

    public function test_the_state_is_the_one_the_health_card_uses(): void
    {
        $this->assertSame('overdue', TicketInsightService::classify(Carbon::parse('2026-12-10')));

        $this->countdown(Ticket::factory()->create(['due_date' => '2026-12-10']))->assertSee('data-state="overdue"', false);
        $this->countdown(Ticket::factory()->create(['due_date' => '2026-12-11 09:00:00']))->assertSee('data-state="overdue"', false);
        $this->countdown(Ticket::factory()->create(['due_date' => '2026-12-14']))->assertSee('data-state="soon"', false);
        $this->countdown(Ticket::factory()->create(['due_date' => '2026-12-15']))->assertSee('data-state="on_time"', false);
    }

    public function test_closed_tickets_drafts_and_tickets_without_a_deadline_show_nothing(): void
    {
        $this->countdown(Ticket::factory()->resolved()->create(['due_date' => '2026-12-20']))->assertDontSee('data-countdown', false);
        $this->countdown(Ticket::factory()->status(TicketStatus::Archived)->create(['due_date' => '2026-12-20']))->assertDontSee('data-countdown', false);
        $this->countdown(Ticket::factory()->status(TicketStatus::Draft)->create(['due_date' => '2026-12-20']))->assertDontSee('data-countdown', false);
        $this->countdown(Ticket::factory()->create(['due_date' => null]))->assertDontSee('data-countdown', false);
    }

    public function test_the_script_carries_the_same_window_as_the_server(): void
    {
        $this->countdown(Ticket::factory()->create(['due_date' => '2026-12-12 09:00:00']))
            ->assertSee('var soonDays = '.TicketInsightService::SOON_DAYS.';', false);
    }

    public function test_the_list_and_the_ticket_page_show_the_countdown(): void
    {
        $this->signIn();
        $ticket = Ticket::factory()->create(['due_date' => '2026-12-13 12:00:00']);

        $this->get(route('tickets.index'))->assertOk()->assertSee('data-countdown', false);
        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('data-countdown', false);
    }

    public function test_no_raw_output_in_the_new_view(): void
    {
        $this->assertStringNotContainsString('{!!', (string) file_get_contents(resource_path('views/components/tickets/countdown.blade.php')));
    }
}
