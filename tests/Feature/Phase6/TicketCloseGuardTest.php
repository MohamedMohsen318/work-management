<?php

declare(strict_types=1);

namespace Tests\Feature\Phase6;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Services\Rules\TicketHasOpenTasksException;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Tech\Tickets\TicketClosureGuard;
use App\Services\Tech\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The closure guard, first half: a ticket with an open task cannot be resolved or archived by anyone
 * except its owner, and the refusal names the tasks.
 *
 * Closing means both closed statuses, so each rule is asserted on the resolve route and on the archive route.
 */
class TicketCloseGuardTest extends TestCase
{
    use RefreshDatabase;

    private Team $operations;

    private User $manager;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operations = Team::factory()->operations()->create();
        $this->manager = $this->makeUser('operationsManager', $this->operations);
        $this->owner = $this->makeUser('owner', $this->operations);
    }

    /** A ticket of the operations team, opened by the given person. */
    private function ticket(User $creator, TicketStatus $status = TicketStatus::Open): Ticket
    {
        return Ticket::factory()->status($status)->create([
            'team_id' => $this->operations->id,
            'created_by' => $creator->id,
        ]);
    }

    private function openTask(Ticket $ticket, TaskStatus $status = TaskStatus::InProgress): Task
    {
        return Task::factory()->status($status)->create([
            'ticket_id' => $ticket->id,
            'team_id' => $ticket->team_id,
            'created_by' => $ticket->created_by,
        ]);
    }

    public function test_a_manager_who_is_not_the_owner_cannot_resolve_a_ticket_with_an_open_task(): void
    {
        $ticket = $this->ticket($this->owner);
        $task = $this->openTask($ticket);

        $this->actingAs($this->manager)
            ->post(route('tickets.resolve', $ticket), ['result' => 'fixed', 'summary' => 'Fixed the printer queue for good.'])
            ->assertSessionHas('error');

        $this->assertSame(TicketStatus::Open, $ticket->refresh()->status);
        $this->assertStringContainsString($task->reference, (string) session('error'));
    }

    public function test_a_manager_who_is_not_the_owner_cannot_archive_a_resolved_ticket_with_an_open_task(): void
    {
        $ticket = $this->ticket($this->owner, TicketStatus::Resolved);
        $task = $this->openTask($ticket, TaskStatus::Blocked);

        $this->actingAs($this->manager)
            ->patch(route('tickets.status', $ticket), ['status' => 'archived'])
            ->assertSessionHas('error');

        $this->assertSame(TicketStatus::Resolved, $ticket->refresh()->status);
        $this->assertStringContainsString($task->reference, (string) session('error'));
    }

    public function test_the_service_refuses_the_move_itself_so_no_caller_can_skip_the_guard(): void
    {
        $ticket = $this->ticket($this->owner, TicketStatus::Resolved);
        $this->openTask($ticket);

        $this->expectException(TicketHasOpenTasksException::class);

        app(TicketService::class)->changeStatus($ticket, TicketStatus::Archived, $this->manager);
    }

    public function test_a_ticket_without_open_tasks_resolves_and_archives_as_before(): void
    {
        $ticket = $this->ticket($this->owner);

        // A finished task is not an open task: the guard looks at TaskStatus::countsAsOpen().
        $this->openTask($ticket, TaskStatus::Completed);
        $this->openTask($ticket, TaskStatus::Cancelled);
        $this->openTask($ticket, TaskStatus::Draft);

        $this->actingAs($this->manager)
            ->post(route('tickets.resolve', $ticket), ['result' => 'fixed', 'summary' => 'Nothing was left open here.'])
            ->assertSessionHasNoErrors();

        $this->assertSame(TicketStatus::Resolved, $ticket->refresh()->status);
        $this->assertNull($ticket->closure_reason);
        $this->assertNull($ticket->closed_with_open_tasks_by);

        $this->actingAs($this->manager)
            ->patch(route('tickets.status', $ticket), ['status' => 'archived'])
            ->assertSessionHasNoErrors();

        $this->assertSame(TicketStatus::Archived, $ticket->refresh()->status);
    }

    public function test_the_guard_counts_only_the_tickets_own_tasks(): void
    {
        $ticket = $this->ticket($this->owner);
        $other = $this->ticket($this->owner);
        $this->openTask($other);

        $this->assertSame([], app(TicketClosureGuard::class)->openTasks($ticket));

        $this->actingAs($this->manager)
            ->post(route('tickets.resolve', $ticket), ['result' => 'fixed', 'summary' => 'This ticket had no tasks at all.'])
            ->assertSessionHasNoErrors();

        $this->assertSame(TicketStatus::Resolved, $ticket->refresh()->status);
    }

    public function test_the_guard_names_every_open_task_in_the_order_they_were_created(): void
    {
        $ticket = $this->ticket($this->owner);
        $first = $this->openTask($ticket, TaskStatus::ToDo);
        $second = $this->openTask($ticket, TaskStatus::ReadyForReview);

        $tasks = app(TicketClosureGuard::class)->openTasks($ticket);

        $this->assertSame([$first->id, $second->id], array_column($tasks, 'id'));
        $this->assertSame([$first->reference, $second->reference], array_column($tasks, 'reference'));
    }

    public function test_the_policy_answers_who_may_attempt_a_closure(): void
    {
        $ticket = $this->ticket($this->owner);
        $member = $this->makeUser('operationsMember', $this->operations);

        $this->assertTrue($this->owner->can('close', $ticket));
        $this->assertTrue($this->manager->can('close', $ticket));
        $this->assertFalse($member->can('close', $ticket), 'a member changes no status');
        $this->assertFalse($this->owner->can('close', $this->ticket($this->owner, TicketStatus::Resolved)), 'a closed ticket has nothing to close');
    }
}
