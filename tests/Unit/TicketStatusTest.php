<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TicketStatus;
use PHPUnit\Framework\TestCase;

class TicketStatusTest extends TestCase
{
    /**
     * Resolved is a target of its own row in paper 4.2: open, in_progress, waiting_for_technical,
     * waiting_for_operations and waiting_for_customer_response may resolve. On hold may not (resume first), and a
     * reopened ticket goes back into progress before it can be resolved again.
     */
    public function test_resolved_is_a_target_of_the_five_open_rows_only(): void
    {
        $this->assertTrue(TicketStatus::Open->canTransitionTo(TicketStatus::Resolved));
        $this->assertTrue(TicketStatus::InProgress->canTransitionTo(TicketStatus::Resolved));

        foreach (TicketStatus::cases() as $status) {
            $resolvable = in_array($status, [
                TicketStatus::Open,
                TicketStatus::InProgress,
                TicketStatus::WaitingForTechnical,
                TicketStatus::WaitingForOperations,
                TicketStatus::WaitingForCustomerResponse,
            ], true);

            $this->assertSame($resolvable, in_array(TicketStatus::Resolved, $status->allowedTransitions(), true), $status->value);
        }

        $this->assertFalse(TicketStatus::OnHold->canTransitionTo(TicketStatus::Resolved), 'resume first');
        $this->assertFalse(TicketStatus::Reopened->canTransitionTo(TicketStatus::Resolved), 'back into progress first');
    }

    public function test_can_be_resolved_covers_exactly_the_rows_that_list_resolved(): void
    {
        $expected = [
            'open' => true,
            'in_progress' => true,
            'waiting_for_technical' => true,
            'waiting_for_operations' => true,
            'waiting_for_customer_response' => true,
            'on_hold' => false,
            'reopened' => false,
            'resolved' => false,
            'draft' => false,
            'archived' => false,
        ];

        foreach (TicketStatus::cases() as $status) {
            $this->assertSame($expected[$status->value], $status->canBeResolved(), $status->value);
        }

        $this->assertSame(['resolved', 'draft', 'archived'], TicketStatus::notOpenValues());
    }
}
