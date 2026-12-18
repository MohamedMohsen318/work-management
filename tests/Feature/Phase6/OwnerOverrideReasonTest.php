<?php

declare(strict_types=1);

namespace Tests\Feature\Phase6;

use App\Enums\ResolutionResult;
use App\Enums\TaskStatus;
use App\Enums\TicketActivityAction;
use App\Enums\TicketStatus;
use App\Services\Rules\ClosureReasonRequiredException;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\Reports\TicketRows;
use App\Services\Tech\Tickets\TicketClosureGuard;
use App\Services\Tech\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The closure guard, second half: the owner may close a ticket that still has open tasks, but only with
 * a written reason of at least ten characters, the reason is visible on the page and in the export, and a reopening
 * takes it out of the live row and into the reopened activity row.
 */
class OwnerOverrideReasonTest extends TestCase
{
    use RefreshDatabase;

    private Team $operations;

    private User $owner;

    private Team $technical;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operations = Team::factory()->operations()->create();
        $this->technical = Team::factory()->technical()->create();
        $this->owner = $this->makeUser('owner', $this->operations);
    }

    private function ticket(TicketStatus $status = TicketStatus::Open): Ticket
    {
        return Ticket::factory()->status($status)->create([
            'team_id' => $this->operations->id,
            'created_by' => $this->owner->id,
        ]);
    }

    private function openTask(Ticket $ticket): Task
    {
        return Task::factory()->status(TaskStatus::InProgress)->create([
            'ticket_id' => $ticket->id,
            'team_id' => $ticket->team_id,
            'created_by' => $ticket->created_by,
        ]);
    }

    public function test_the_owner_closes_with_open_tasks_when_the_reason_is_long_enough(): void
    {
        $ticket = $this->ticket();
        $task = $this->openTask($ticket);
        $reason = 'Customer accepted the workaround until the vendor patch lands.';

        $this->actingAs($this->owner)
            ->post(route('tickets.resolve', $ticket), ['result' => 'fixed', 'summary' => 'Workaround shipped to the customer.', 'closure_reason' => $reason])
            ->assertSessionHasNoErrors();

        $ticket->refresh();

        $this->assertSame(TicketStatus::Resolved, $ticket->status);
        $this->assertSame($reason, $ticket->closure_reason);
        $this->assertSame($this->owner->id, (int) $ticket->closed_with_open_tasks_by);

        $row = TicketActivity::query()
            ->where('ticket_id', $ticket->id)
            ->where('action', TicketActivityAction::ClosedWithOpenTasks->value)
            ->firstOrFail();

        $this->assertSame($reason, $row->meta['reason']);
        $this->assertSame([$task->reference], $row->meta['open_tasks']);
        $this->assertSame(1, $row->meta['count']);
        $this->assertSame($this->owner->id, (int) $row->actor_id);
    }

    public function test_a_short_reason_is_a_validation_error_on_the_route(): void
    {
        $ticket = $this->ticket();
        $this->openTask($ticket);

        $this->actingAs($this->owner)
            ->post(route('tickets.resolve', $ticket), ['result' => 'fixed', 'summary' => 'Workaround shipped to the customer.', 'closure_reason' => 'too short'])
            ->assertSessionHasErrors('closure_reason');

        $this->assertSame(TicketStatus::Open, $ticket->refresh()->status);
        $this->assertNull($ticket->closure_reason);
    }

    public function test_a_missing_reason_is_refused_by_the_guard_itself(): void
    {
        $ticket = $this->ticket();
        $this->openTask($ticket);

        try {
            app(TicketService::class)->resolve($ticket, ResolutionResult::Fixed, 'Workaround shipped to the customer.', $this->owner);
            $this->fail('The guard let a closure through without a reason.');
        } catch (ClosureReasonRequiredException $e) {
            $this->assertTrue($e->missing);
            $this->assertSame(TicketClosureGuard::MINIMUM_REASON, $e->minimum);
        }

        $this->assertSame(TicketStatus::Open, $ticket->refresh()->status);
    }

    public function test_nine_characters_are_refused_and_ten_are_enough(): void
    {
        $guard = app(TicketClosureGuard::class);
        $ticket = $this->ticket();
        $this->openTask($ticket);

        try {
            $guard->assertCanClose($ticket, TicketStatus::Resolved, $this->owner, '123456789');
            $this->fail('Nine characters were accepted.');
        } catch (ClosureReasonRequiredException $e) {
            $this->assertFalse($e->missing);
        }

        $guard->assertCanClose($ticket, TicketStatus::Resolved, $this->owner, '1234567890');
        $this->assertTrue(true);
    }

    public function test_the_reason_is_counted_in_characters_not_bytes(): void
    {
        $ticket = $this->ticket();
        $this->openTask($ticket);

        // Nine Arabic letters plus one space: ten characters, more than ten bytes.
        app(TicketClosureGuard::class)->assertCanClose($ticket, TicketStatus::Resolved, $this->owner, 'شكرا للعميل');
        $this->assertTrue(true);
    }

    public function test_the_owner_can_archive_a_resolved_ticket_with_open_tasks_and_a_reason(): void
    {
        $ticket = $this->ticket(TicketStatus::Resolved);
        $this->openTask($ticket);

        $this->actingAs($this->owner)
            ->patch(route('tickets.status', $ticket), ['status' => 'archived', 'closure_reason' => 'Archived with the customer agreement on file.'])
            ->assertSessionHasNoErrors();

        $ticket->refresh();

        $this->assertSame(TicketStatus::Archived, $ticket->status);
        $this->assertSame('Archived with the customer agreement on file.', $ticket->closure_reason);
    }

    public function test_the_reason_is_on_the_ticket_page_and_in_the_export(): void
    {
        $ticket = $this->ticket();
        $this->openTask($ticket);
        $reason = 'Closed after the customer signed off on the workaround.';

        $this->actingAs($this->owner)->post(route('tickets.resolve', $ticket), [
            'result' => 'fixed', 'summary' => 'Workaround shipped to the customer.', 'closure_reason' => $reason,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->get(route('tickets.show', $ticket->refresh()))
            ->assertOk()
            ->assertSee($reason)
            ->assertSee(__('workflow.closure_reason'));

        $rows = app(TicketRows::class);

        // The reason is a declared column of the PDF and the Excel file; the CSV headers stay frozen as shipped.
        $this->assertContains('closure_reason', TicketRows::COLUMNS);
        $this->assertSame($reason, $rows->display($ticket)['closure_reason']);
        $this->assertArrayNotHasKey('closure_reason', TicketRows::CSV_HEADERS);
    }

    public function test_reopening_moves_the_record_into_the_reopened_row_and_clears_the_columns(): void
    {
        $ticket = $this->ticket();
        $this->openTask($ticket);
        $reason = 'Closed after the customer signed off on the workaround.';

        $this->actingAs($this->owner)->post(route('tickets.resolve', $ticket), [
            'result' => 'fixed', 'summary' => 'Workaround shipped to the customer.', 'closure_reason' => $reason,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)
            ->patch(route('tickets.status', $ticket), ['status' => 'reopened', 'handoff_team_id' => $this->technical->id, 'note' => 'Reopened: the workaround did not hold.'])
            ->assertSessionHasNoErrors();

        $ticket->refresh();

        $this->assertSame(TicketStatus::Reopened, $ticket->status);
        $this->assertNull($ticket->closure_reason, 'a live ticket carries no reason for a closure that has ended');
        $this->assertNull($ticket->closed_with_open_tasks_by);

        $row = TicketActivity::query()
            ->where('ticket_id', $ticket->id)
            ->where('action', TicketActivityAction::Reopened->value)
            ->firstOrFail();

        $this->assertSame($reason, $row->meta['closure']['closure_reason']);
        $this->assertSame($this->owner->id, (int) $row->meta['closure']['closed_with_open_tasks_by']);
    }
}
