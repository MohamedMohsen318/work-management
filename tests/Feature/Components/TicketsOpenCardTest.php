<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use App\Enums\Priority;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketInsightService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;

/** <x-tickets.open-card>: the open-tickets counter. A wrapper around the shared counter card. */
class TicketsOpenCardTest extends ComponentTestCase
{
    use RefreshDatabase;

    public function test_it_links_to_the_ticket_list_and_counts_what_the_viewer_may_see(): void
    {
        $this->signIn('admin');
        Ticket::factory()->create(['priority' => Priority::Critical->value, 'due_date' => now()->subDays(3)]);
        Ticket::factory()->create(['priority' => Priority::Low->value]);

        $html = $this->render('<x-tickets.open-card />');

        $this->assertStringContainsString('href="'.route('tickets.index').'"', $html);
        $this->assertStringContainsString('aria-label="Open tickets"', $html);
        $this->assertStringContainsString('>2</span>', $html);
        $this->assertStringContainsString('1 critical', $html);
        $this->assertStringContainsString('1 overdue', $html);
        $this->assertStringContainsString('data-lucide="ticket"', $html);
    }

    public function test_it_renders_zero_when_there_is_nothing(): void
    {
        $this->signIn('admin');

        $this->assertStringContainsString('>0</span>', $this->render('<x-tickets.open-card />'));
    }

    public function test_it_speaks_arabic_when_the_viewer_does(): void
    {
        $this->signIn('admin');
        app()->setLocale('ar');

        $this->assertStringContainsString('aria-label="'.__('ticket_insights.open_card.title').'"', $this->render('<x-tickets.open-card />'));
    }

    #[Group('after-change')]
    public function test_the_wrapper_prints_exactly_what_the_shared_counter_card_prints(): void
    {
        $this->signIn('admin');
        Ticket::factory()->create(['priority' => Priority::Critical->value]);

        $wrapper = $this->render('<x-tickets.open-card />');
        $shared = $this->render('<x-stat-card :href="route(\'tickets.index\')" :label="__(\'ticket_insights.open_card.title\')" :value="$s[\'total\']" icon="ticket" tone="good" :hint="__(\'ticket_insights.open_card.hint\', $s)" />', [
            's' => app(TicketInsightService::class)->openCard(auth()->user()),
        ]);

        $this->assertSame($this->normalised($shared), $this->normalised($wrapper));
    }
}
