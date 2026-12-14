<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ActivityEvent;
use App\Models\ActivityLog;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QaWorld;
use Tests\TestCase;

/**
 * The people who held a ticket when it was resolved are written into the "resolved" activity row
 * (properties.assignees: list of {id, name}, same shape as the task completion snapshot).
 */
class TicketResolveSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private QaWorld $w;

    protected function setUp(): void
    {
        parent::setUp();

        $this->w = QaWorld::build();
    }

    private function resolve(Ticket $ticket): void
    {
        $this->actingAs($this->w->pm)
            ->post(route('tickets.resolve', $ticket), ['result' => 'fixed', 'summary' => 'The orders sync was repaired.'])
            ->assertSessionHasNoErrors();
    }

    /** @return list<ActivityLog> newest first */
    private function resolvedRows(Ticket $ticket): array
    {
        return ActivityLog::query()
            ->where('subject_type', $ticket->getMorphClass())->where('subject_id', $ticket->id)
            ->where('event', ActivityEvent::Resolved->value)
            ->latest('id')->get()->all();
    }

    /** @return list<array{id: int, name: string}> */
    private function pair(User ...$users): array
    {
        return collect($users)->sortBy('id')->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name])->values()->all();
    }

    public function test_resolving_stores_who_held_the_ticket_at_that_moment(): void
    {
        $ticket = $this->w->ticket;
        $ticket->assignees()->attach($this->w->teammate->id);

        $this->resolve($ticket);

        $rows = $this->resolvedRows($ticket);
        $this->assertCount(1, $rows);
        $this->assertSame($this->pair($this->w->assignee, $this->w->teammate), $rows[0]->properties['assignees']);
        $this->assertSame('fixed', $rows[0]->properties['result']); // the existing keys are still there
    }

    public function test_changing_the_assignees_afterwards_does_not_change_the_snapshot(): void
    {
        $ticket = $this->w->ticket;
        $this->resolve($ticket);

        $this->actingAs($this->w->pm)
            ->put(route('tickets.update', $ticket), ['assignee_ids' => [$this->w->teammate->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame([$this->w->teammate->id], $ticket->assignees()->pluck('users.id')->all());
        $this->assertSame($this->pair($this->w->assignee), $this->resolvedRows($ticket)[0]->properties['assignees']);
    }

    public function test_resolving_keeps_the_assignees_on_the_ticket(): void
    {
        $this->resolve($this->w->ticket);

        $this->assertSame([$this->w->assignee->id], $this->w->ticket->assignees()->pluck('users.id')->all());
    }

    public function test_reopening_and_resolving_again_writes_a_new_snapshot_and_keeps_the_old_one(): void
    {
        $ticket = $this->w->ticket;
        $this->resolve($ticket);

        $this->actingAs($this->w->pm)->patch(route('tickets.status', $ticket), ['status' => 'reopened'])->assertSessionHasNoErrors();
        $this->put(route('tickets.update', $ticket), ['assignee_ids' => [$this->w->teammate->id]])->assertSessionHasNoErrors();
        $this->resolve($ticket);

        $rows = $this->resolvedRows($ticket);
        $this->assertCount(2, $rows);
        $this->assertSame($this->pair($this->w->teammate), $rows[0]->properties['assignees'], 'the newest row is the one that counts');
        $this->assertSame($this->pair($this->w->assignee), $rows[1]->properties['assignees']);
    }
}
