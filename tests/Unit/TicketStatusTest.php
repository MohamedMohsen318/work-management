<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TicketStatus;
use PHPUnit\Framework\TestCase;

class TicketStatusTest extends TestCase
{
    public function test_resolved_is_never_a_transition_target(): void
    {
        $this->assertFalse(TicketStatus::Open->canTransitionTo(TicketStatus::Resolved));

        foreach (TicketStatus::cases() as $status) {
            $this->assertNotContains(TicketStatus::Resolved, $status->allowedTransitions(), $status->value);
        }
    }

    public function test_can_be_resolved_covers_exactly_the_open_statuses(): void
    {
        $expected = [
            'open' => true, 'in_progress' => true, 'waiting_for_operations' => true,
            'waiting_for_customer_response' => true, 'on_hold' => true, 'reopened' => true,
            'resolved' => false, 'draft' => false, 'archived' => false,
        ];

        foreach (TicketStatus::cases() as $status) {
            $this->assertSame($expected[$status->value], $status->canBeResolved(), $status->value);
        }

        $this->assertSame(['resolved', 'draft', 'archived'], TicketStatus::notOpenValues());
    }
}
