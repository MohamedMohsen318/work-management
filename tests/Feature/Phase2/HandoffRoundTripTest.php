<?php

declare(strict_types=1);

namespace Tests\Feature\Phase2;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Enums\WorkflowOwner;
use App\Models\TicketActivity;
use App\Services\Rules\HandoffNoteRequiredException;
use App\Services\Tech\Tickets\TicketPeopleService;
use App\Services\Tech\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\Phase2World;
use Tests\TestCase;

class HandoffRoundTripTest extends TestCase
{
    use Phase2World, RefreshDatabase;

    public function test_the_full_loop_records_every_step(): void
    {
        $operations = $this->operationsTeam();
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($operations);
        $operationsPerson = $this->operationsMember($operations);
        $technicalPerson = $this->technicalMember($technical);
        $ticket->assignees()->attach($operationsPerson->id);

        $operationsManager = $this->operationsManager($operations);
        $technicalManager = $this->technicalManager($technical);
        $service = app(TicketService::class);

        $service->changeStatus($ticket, TicketStatus::WaitingForTechnical, $operationsManager, $technical->id, 'Access is ready, printer on floor 2');
        $ticket->refresh();

        $this->assertSame(TicketStatus::WaitingForTechnical, $ticket->status);
        $this->assertSame((int) $technical->id, (int) $ticket->team_id);
        $this->assertSame(WorkflowOwner::Tech, $ticket->status->owner());
        $this->assertSame(1, $ticket->activities()->where('action', 'status_changed')->count(), 'one status row for the handoff');

        $handoff = $ticket->activities()->where('action', 'status_changed')->latest('id')->first();
        $this->assertSame('Access is ready, printer on floor 2', $handoff->meta['note']);
        $this->assertSame((int) $operations->id, (int) $handoff->meta['from_team_id']);
        $this->assertSame((int) $technical->id, (int) $handoff->meta['to_team_id']);

        $service->changeStatus($ticket->fresh(), TicketStatus::InProgress, $technicalManager);
        $ticket->refresh();

        $this->assertSame(TicketStatus::InProgress, $ticket->status);
        $pickup = $ticket->activities()->where('action', 'status_changed')->latest('id')->first();
        $this->assertSame((int) $technicalManager->id, $pickup->meta['picked_up_by'], 'the pickup is recorded (Q-20)');

        app(TicketService::class);
        $task = $this->taskOn($ticket, $technical, 'in_progress', $technicalManager);
        app(TicketPeopleService::class)->syncAssignees($ticket->fresh(), [$technicalPerson->id], $technicalManager);

        $this->assertSame((int) $technicalPerson->id, (int) app(TicketPeopleService::class)->primary($ticket->fresh())->id, 'the earliest assignee is the primary when nobody was recorded');

        $task->forceFill(['status' => TaskStatus::Blocked])->save();

        $service->changeStatus($ticket->fresh(), TicketStatus::WaitingForOperations, $technicalManager, $operations->id, 'Waiting for the vendor');
        $ticket->refresh();

        $this->assertSame(TicketStatus::WaitingForOperations, $ticket->status);
        $this->assertSame((int) $operations->id, (int) $ticket->team_id);
        $this->assertSame(WorkflowOwner::Operations, $ticket->status->owner());
        $this->assertTrue($ticket->assignees()->whereKey($operationsPerson->id)->exists(), 'operations is an assignee again');
        $this->assertTrue($ticket->followers()->whereKey($technicalPerson->id)->exists(), 'technical follows now');
        $this->assertSame((int) $technical->id, (int) $task->fresh()->team_id, 'the task stayed with technical');

        $owners = TicketActivity::query()->where('ticket_id', $ticket->id)->whereNotNull('to_status')->orderBy('id')->pluck('to_workflow_owner')->all();
        $this->assertSame([WorkflowOwner::Tech, WorkflowOwner::Tech, WorkflowOwner::Operations], $owners);
    }

    public function test_a_handoff_without_a_note_is_refused(): void
    {
        $operations = $this->operationsTeam();
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($operations);

        $this->expectException(HandoffNoteRequiredException::class);

        app(TicketService::class)->changeStatus($ticket, TicketStatus::WaitingForTechnical, $this->operationsManager($operations), $technical->id, '   ');
    }
}
