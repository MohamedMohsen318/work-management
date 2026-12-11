<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Services\TicketListService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The numbers on the Technical / Operations tabs and the customer suggestions. */
class TicketListServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): TicketListService
    {
        return app(TicketListService::class);
    }

    public function test_the_counts_split_tickets_by_needs_tech(): void
    {
        Ticket::factory()->count(3)->create(['needs_tech' => true]);
        Ticket::factory()->count(2)->create(['needs_tech' => false]);

        $this->assertSame(['all' => 5, 'technical' => 3, 'operations' => 2], $this->service()->typeCounts([]));
    }

    public function test_the_counts_are_zero_when_there_are_no_tickets(): void
    {
        $this->assertSame(['all' => 0, 'technical' => 0, 'operations' => 0], $this->service()->typeCounts([]));
    }

    public function test_deleted_tickets_are_not_counted(): void
    {
        Ticket::factory()->create(['needs_tech' => true]);
        Ticket::factory()->create(['needs_tech' => true])->delete();

        $this->assertSame(1, $this->service()->typeCounts([])['technical']);
    }

    public function test_the_counts_follow_the_other_filters(): void
    {
        Ticket::factory()->count(2)->create(['needs_tech' => true, 'status' => TicketStatus::Open]);
        Ticket::factory()->create(['needs_tech' => true, 'status' => TicketStatus::OnHold]);
        Ticket::factory()->create(['needs_tech' => false, 'status' => TicketStatus::OnHold]);

        $this->assertSame(['all' => 2, 'technical' => 1, 'operations' => 1], $this->service()->typeCounts(['status' => 'on_hold']));
    }

    public function test_the_tab_and_the_page_never_change_the_counts(): void
    {
        Ticket::factory()->count(2)->create(['needs_tech' => true]);
        Ticket::factory()->create(['needs_tech' => false]);

        $all = $this->service()->typeCounts([]);

        $this->assertSame($all, $this->service()->typeCounts(['type' => 'technical']));
        $this->assertSame($all, $this->service()->typeCounts(['type' => 'operations', 'page' => 3]));
    }

    public function test_customer_suggestions_are_distinct_sorted_and_only_from_live_tickets(): void
    {
        Ticket::factory()->create(['customer' => 'Initech']);
        Ticket::factory()->create(['customer' => 'Acme Co']);
        Ticket::factory()->create(['customer' => 'Acme Co']);
        Ticket::factory()->create(['customer' => 'Globex']);
        Ticket::factory()->create(['customer' => null]);
        Ticket::factory()->create(['customer' => '']);
        Ticket::factory()->create(['customer' => 'Ghost Inc'])->delete();

        $this->assertSame(['Acme Co', 'Globex', 'Initech'], $this->service()->customers());
    }

    public function test_the_suggestions_are_capped(): void
    {
        $this->assertSame(200, TicketListService::CUSTOMER_SUGGESTIONS);
        $this->assertSame([], $this->service()->customers());
    }
}
