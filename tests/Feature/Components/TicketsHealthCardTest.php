<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketInsightService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;

/** <x-tickets.health-card>: deadline health of the tickets. A wrapper around the shared health card. */
class TicketsHealthCardTest extends ComponentTestCase
{
    use RefreshDatabase;

    public function test_an_empty_system_is_healthy_with_four_empty_rows(): void
    {
        $this->signIn('admin');

        $html = $this->render('<x-tickets.health-card />');

        $this->assertStringContainsString('data-health-level="healthy"', $html);
        $this->assertStringContainsString('Ticket health', $html);

        foreach (['on_time', 'soon', 'overdue', 'no_deadline'] as $row) {
            $this->assertStringContainsString('data-health-row="'.$row.'"', $html, $row);
        }

        $this->assertSame(4, substr_count($html, 'style="width: 0%"'));
    }

    public function test_many_overdue_tickets_make_it_at_risk_and_fill_the_bar(): void
    {
        $this->signIn('admin');
        Ticket::factory()->count(2)->create(['due_date' => now()->subDays(4)]);

        $html = $this->render('<x-tickets.health-card />');

        $this->assertStringContainsString('data-health-level="at_risk"', $html);
        $this->assertStringContainsString('At risk', $html);
        $this->assertStringContainsString('style="width: 100%"', $html);
    }

    public function test_it_prints_its_own_thresholds_and_hides_the_stalled_line_when_zero(): void
    {
        $this->signIn('admin');

        $html = $this->render('<x-tickets.health-card />');

        $this->assertStringContainsString(TicketInsightService::AT_RISK_OVERDUE_PERCENT.'%', $html);
        $this->assertStringContainsString('within '.TicketInsightService::SOON_DAYS.' days', $html);
        $this->assertStringNotContainsString('have been waiting for', $html);
    }

    public function test_it_renders_in_arabic(): void
    {
        $this->signIn('admin');
        app()->setLocale('ar');

        $this->assertStringContainsString(__('ticket_insights.health.title'), $this->render('<x-tickets.health-card />'));
    }

    #[Group('after-change')]
    public function test_the_wrapper_prints_exactly_what_the_shared_health_card_prints(): void
    {
        $this->signIn('admin');
        Ticket::factory()->count(2)->create(['due_date' => now()->subDays(4)]);
        Ticket::factory()->create(['due_date' => now()->addDays(20)]);

        $wrapper = $this->render('<x-tickets.health-card />');
        $shared = $this->render('<x-health-card :health="$h" lang="ticket_insights.health" :soon-days="$soon" :risk-percent="$risk" :stalled-days="$stalled" />', [
            'h' => app(TicketInsightService::class)->health(auth()->user()),
            'soon' => TicketInsightService::SOON_DAYS,
            'risk' => TicketInsightService::AT_RISK_OVERDUE_PERCENT,
            'stalled' => TicketInsightService::LONG_STALLED_DAYS,
        ]);

        $this->assertSame($this->normalised($shared), $this->normalised($wrapper));
    }
}
