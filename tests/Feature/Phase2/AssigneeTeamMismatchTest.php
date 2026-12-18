<?php

declare(strict_types=1);

namespace Tests\Feature\Phase2;

use App\Enums\TicketStatus;
use App\Services\Rules\AssigneeTeamMismatchException;
use App\Services\Tech\Tickets\TicketPeopleService;
use App\Services\Tech\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\Phase2World;
use Tests\TestCase;

/**
 * An assignee belongs to the team that currently holds the ticket. On the handoff the leaving
 * team's assignees become followers, and on the return they are promoted back in the same transaction.
 */
class AssigneeTeamMismatchTest extends TestCase
{
    use Phase2World, RefreshDatabase;

    public function test_an_operations_manager_cannot_assign_a_technical_member(): void
    {
        $operations = $this->operationsTeam();
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($operations);
        $technicalPerson = $this->technicalMember($technical);

        $this->expectException(AssigneeTeamMismatchException::class);

        app(TicketPeopleService::class)->syncAssignees($ticket, [$technicalPerson->id], $this->operationsManager($operations));
    }

    public function test_the_owner_may_assign_across_teams(): void
    {
        $operations = $this->operationsTeam();
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($operations);
        $technicalPerson = $this->technicalMember($technical);

        app(TicketPeopleService::class)->syncAssignees($ticket, [$technicalPerson->id], $this->owner());

        $this->assertTrue($ticket->assignees()->whereKey($technicalPerson->id)->exists());
    }

    public function test_the_handoff_demotes_operations_assignees_and_the_return_promotes_them_back(): void
    {
        $operations = $this->operationsTeam();
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($operations);
        $operationsPerson = $this->operationsMember($operations);
        $technicalPerson = $this->technicalMember($technical);
        $service = app(TicketService::class);

        $ticket->assignees()->attach($operationsPerson->id);

        $service->changeStatus($ticket, TicketStatus::WaitingForTechnical, $this->operationsManager($operations), $technical->id, 'Please investigate');
        $ticket->refresh();

        $this->assertFalse($ticket->assignees()->whereKey($operationsPerson->id)->exists(), 'the leaving team is no longer an assignee');
        $this->assertTrue($ticket->followers()->whereKey($operationsPerson->id)->exists(), 'and keeps read access as a follower');

        // Technical picks the ticket up and takes it.
        $service->changeStatus($ticket->fresh(), TicketStatus::InProgress, $this->technicalManager($technical));
        app(TicketPeopleService::class)->syncAssignees($ticket->fresh(), [$technicalPerson->id], $this->technicalManager($technical));

        $service->changeStatus($ticket->fresh(), TicketStatus::WaitingForOperations, $this->technicalManager($technical), $operations->id, 'Cannot reach the vendor');
        $ticket->refresh();

        $this->assertTrue($ticket->assignees()->whereKey($operationsPerson->id)->exists(), 'operations is promoted back on the return');
        $this->assertFalse($ticket->assignees()->whereKey($technicalPerson->id)->exists(), 'technical is demoted on the return');
        $this->assertTrue($ticket->followers()->whereKey($technicalPerson->id)->exists());
    }
}
