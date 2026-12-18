<?php

declare(strict_types=1);

namespace Tests\Feature\Phase2;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Services\Rules\HandoffWithOpenTasksException;
use App\Services\Rules\ReturnWithActiveTasksException;
use App\Services\Rules\TaskScopeException;
use App\Services\Rules\TaskTeamMismatchException;
use App\Models\Task;
use App\Services\Operations\Work\TaskService;
use App\Services\Operations\Work\TaskTeamGuard;
use App\Services\Tech\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\Phase2World;
use Tests\TestCase;

/**
 * The whole rule: a task is created with the ticket's team, its team never changes afterwards, a handoff
 * never cascades, and the team that left keeps a read-only window that closes with its last open task.
 */
class TaskTeamGuardTest extends TestCase
{
    use Phase2World, RefreshDatabase;

    public function test_a_task_is_created_with_the_tickets_team(): void
    {
        $operations = $this->operationsTeam();
        $ticket = $this->ticketIn($operations);
        $manager = $this->operationsManager($operations);

        $task = app(TaskService::class)->create([
            'title' => 'Call the customer',
            'priority' => 'low',
            'team_id' => $operations->id,
            'ticket_id' => $ticket->id,
        ], $this->owner());

        $this->assertSame((int) $operations->id, (int) $task->team_id);
        $this->assertSame((int) $ticket->id, (int) $task->ticket_id);
    }

    public function test_a_task_cannot_be_created_for_another_team_than_the_tickets(): void
    {
        $operations = $this->operationsTeam();
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($operations);

        // The owner is the one actor who may use any team, so this isolates the 4.7 rule from the membership rule.
        $this->expectException(TaskTeamMismatchException::class);

        app(TaskService::class)->create([
            'title' => 'Wrong team task',
            'priority' => 'low',
            'team_id' => $technical->id,
            'ticket_id' => $ticket->id,
        ], $this->owner());
    }

    public function test_a_tasks_team_never_changes_for_anybody_the_owner_included(): void
    {
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($technical, TicketStatus::InProgress);
        $task = $this->taskOn($ticket, $technical);
        $other = $this->technicalTeam();

        $this->expectException(TaskScopeException::class);

        app(TaskTeamGuard::class)->assertTeamUnchanged($task, $other->id);
    }

    public function test_operations_cannot_hand_over_while_its_own_task_is_open(): void
    {
        $operations = $this->operationsTeam();
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($operations);
        $this->taskOn($ticket, $operations, TaskStatus::ToDo->value);

        $this->expectException(HandoffWithOpenTasksException::class);

        app(TicketService::class)->changeStatus(
            $ticket,
            TicketStatus::WaitingForTechnical,
            $this->operationsManager($operations),
            $technical->id,
            'Please investigate',
        );
    }

    public function test_operations_may_hand_over_once_its_tasks_are_closed(): void
    {
        $operations = $this->operationsTeam();
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($operations);
        $this->taskOn($ticket, $operations, TaskStatus::Completed->value);

        $moved = app(TicketService::class)->changeStatus(
            $ticket,
            TicketStatus::WaitingForTechnical,
            $this->operationsManager($operations),
            $technical->id,
            'Please investigate',
        );

        $this->assertSame(TicketStatus::WaitingForTechnical, $moved->status);
        $this->assertSame((int) $technical->id, (int) $moved->team_id);
    }

    public function test_technical_cannot_return_while_a_task_is_still_running(): void
    {
        $operations = $this->operationsTeam();
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($technical, TicketStatus::InProgress);
        $this->taskOn($ticket, $technical, TaskStatus::InProgress->value);

        $this->expectException(ReturnWithActiveTasksException::class);

        app(TicketService::class)->changeStatus(
            $ticket,
            TicketStatus::WaitingForOperations,
            $this->technicalManager($technical),
            $operations->id,
            'Cannot proceed',
        );
    }

    public function test_technical_may_return_with_a_blocked_task_and_it_becomes_stranded(): void
    {
        $operations = $this->operationsTeam();
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($technical, TicketStatus::InProgress);
        $blocked = $this->taskOn($ticket, $technical, TaskStatus::Blocked->value);

        $moved = app(TicketService::class)->changeStatus(
            $ticket,
            TicketStatus::WaitingForOperations,
            $this->technicalManager($technical),
            $operations->id,
            'Waiting for the vendor',
        );

        $this->assertSame((int) $operations->id, (int) $moved->team_id);
        $this->assertSame((int) $technical->id, (int) $blocked->fresh()->team_id, 'a handoff never cascades to tasks');
        $this->assertSame(TaskStatus::Blocked, $blocked->fresh()->status);
    }

    /** The window of 4.7: the team that left reads the ticket while it holds an open task, and nothing else. */
    public function test_the_stranded_window_is_open_while_the_task_is_open_and_closes_with_it(): void
    {
        $operations = $this->operationsTeam();
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($technical, TicketStatus::InProgress);
        $task = $this->taskOn($ticket, $technical, TaskStatus::Blocked->value);

        app(TicketService::class)->changeStatus(
            $ticket,
            TicketStatus::WaitingForOperations,
            $this->technicalManager($technical),
            $operations->id,
            'Waiting for the vendor',
        );

        $guard = app(TaskTeamGuard::class);
        $member = $this->technicalMember($technical);

        $this->assertTrue($guard->holdsOpenTaskOn($ticket->fresh(), $member), 'technical still holds an open task');

        $task->forceFill(['status' => TaskStatus::Completed])->save();

        $this->assertFalse($guard->holdsOpenTaskOn($ticket->fresh(), $member), 'the window closes with the last open task');
    }

    public function test_the_current_team_sees_the_stranded_task_and_cannot_edit_it(): void
    {
        $operations = $this->operationsTeam();
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($technical, TicketStatus::InProgress);
        $task = $this->taskOn($ticket, $technical, TaskStatus::Blocked->value);

        app(TicketService::class)->changeStatus(
            $ticket,
            TicketStatus::WaitingForOperations,
            $this->technicalManager($technical),
            $operations->id,
            'Waiting for the vendor',
        );

        $operationsManager = $this->operationsManager($operations);

        $this->assertTrue($operationsManager->can('view', $task->fresh()), 'the current team sees the stranded task');
        $this->assertFalse($operationsManager->can('update', $task->fresh()), 'and touches nothing');
        $this->assertFalse($operationsManager->can('delete', $task->fresh()));
    }
}
