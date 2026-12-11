<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TicketStatus;
use Tests\TestCase;

/** Draft and Archived are real ticket statuses: every match on TicketStatus has to know them. */
class TicketStatusDraftArchiveTest extends TestCase
{
    public function test_draft_and_archived_are_real_cases(): void
    {
        $this->assertSame('draft', TicketStatus::Draft->value);
        $this->assertSame('archived', TicketStatus::Archived->value);
        $this->assertContains('draft', TicketStatus::values());
        $this->assertContains('archived', TicketStatus::values());
        $this->assertTrue(TicketStatus::Draft->isDraft());
        $this->assertTrue(TicketStatus::Archived->isArchived());
        $this->assertFalse(TicketStatus::Open->isDraft());
        $this->assertFalse(TicketStatus::Resolved->isArchived());
    }

    public function test_workflow_owner_never_throws_for_any_case_and_both_new_ones_stop_the_clock(): void
    {
        foreach (TicketStatus::cases() as $status) {
            $status->workflowOwner(); // an exhaustive match that misses a case throws UnhandledMatchError here
        }

        $this->assertNull(TicketStatus::Draft->workflowOwner());
        $this->assertNull(TicketStatus::Archived->workflowOwner());
    }

    public function test_archived_counts_as_closed_and_draft_does_not(): void
    {
        $this->assertTrue(TicketStatus::Resolved->isClosed());
        $this->assertTrue(TicketStatus::Archived->isClosed());
        $this->assertFalse(TicketStatus::Draft->isClosed());
        $this->assertFalse(TicketStatus::Open->isClosed());
    }

    public function test_neither_new_status_is_a_waiting_status(): void
    {
        $this->assertFalse(TicketStatus::Draft->isWaiting());
        $this->assertFalse(TicketStatus::Archived->isWaiting());
    }

    public function test_the_new_transitions(): void
    {
        $this->assertSame([TicketStatus::Open], TicketStatus::Draft->allowedTransitions());
        $this->assertSame([TicketStatus::Open], TicketStatus::Archived->allowedTransitions());
        $this->assertSame([TicketStatus::Reopened, TicketStatus::Archived], TicketStatus::Resolved->allowedTransitions());
    }

    public function test_nothing_else_leads_to_draft_or_archived(): void
    {
        foreach (TicketStatus::cases() as $status) {
            $this->assertFalse($status->canTransitionTo(TicketStatus::Draft), "{$status->value} must not go back to draft");

            if ($status !== TicketStatus::Resolved) {
                $this->assertFalse($status->canTransitionTo(TicketStatus::Archived), "{$status->value} can only be archived once resolved");
            }
        }

        $this->assertFalse(TicketStatus::Draft->canTransitionTo(TicketStatus::Resolved), 'a draft is published before it is resolved');
        $this->assertFalse(TicketStatus::Archived->canTransitionTo(TicketStatus::Reopened), 'an archived ticket is restored to Open');
    }
}
