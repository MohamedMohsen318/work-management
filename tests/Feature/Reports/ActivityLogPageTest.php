<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TicketActivityAction;
use App\Enums\UserEventAction;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\UserEvent;
use App\Services\Reports\ActivityFeedQuery;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The activity page over the four activity tables (architecture paper 2.6.1). A row is identified by its subject type
 * and its id together, because two tables can hold the same id.
 */
class ActivityLogPageTest extends TestCase
{
    use RefreshDatabase;

    private function ticketRow(Ticket $ticket, array $attributes = []): TicketActivity
    {
        return TicketActivity::query()->create($attributes + [
            'ticket_id' => $ticket->id,
            'action' => TicketActivityAction::Created,
        ]);
    }

    /** @return list<string> type:id, newest first */
    private function keysFor(array $filters): array
    {
        return $this->get(route('activity.index', $filters))->assertOk()->viewData('rows')->getCollection()
            ->map(fn (object $row): string => $row->subject_type.':'.$row->id)->all();
    }

    public function test_every_role_can_open_the_log(): void
    {
        foreach (['admin', 'projectManager', 'outsider', null] as $state) {
            $this->signIn($state);
            $this->get(route('activity.index'))->assertOk();
        }
    }

    public function test_it_filters_by_action_user_and_item_type(): void
    {
        $admin = $this->signIn('admin');
        $other = $this->makeUser();
        $ticket = Ticket::factory()->create();
        $task = Task::factory()->create();

        // The factories write their own rows; the test starts from an empty stream so each filter has one answer.
        TicketActivity::query()->delete();
        TaskActivity::query()->delete();
        UserEvent::query()->delete();

        $created = $this->ticketRow($ticket, ['actor_id' => $admin->id]);
        $role = UserEvent::query()->create([
            'user_id' => $other->id, 'actor_id' => $other->id,
            'action' => UserEventAction::RoleChanged, 'meta' => ['from' => 'technical_team_member', 'to' => 'owner'],
        ]);
        TaskActivity::query()->create(['task_id' => $task->id, 'action' => 'created']);

        $this->assertSame(['user:'.$role->id], $this->keysFor(['event' => 'role_changed']));
        $this->assertSame(['ticket:'.$created->id], $this->keysFor(['causer_id' => $admin->id]));
        $this->assertSame(['ticket:'.$created->id], $this->keysFor(['subject_type' => 'ticket']));
    }

    public function test_dates_are_cairo_days(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create();
        // 00:30 in Cairo is still the previous day in UTC.
        $at = CarbonImmutable::parse('2026-03-02 00:30:00', 'Africa/Cairo')->setTimezone(config('app.timezone'));
        $row = $this->ticketRow($ticket, ['created_at' => $at->format('Y-m-d H:i:s')]);

        $this->assertSame(['ticket:'.$row->id], $this->keysFor(['date_from' => '2026-03-02', 'date_to' => '2026-03-02']));
        $this->assertSame([], $this->keysFor(['date_to' => '2026-03-01']));
    }

    public function test_it_is_paginated_newest_first(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create();
        TicketActivity::query()->delete();

        foreach (range(1, ActivityFeedQuery::PER_PAGE + 1) as $i) {
            $this->ticketRow($ticket, ['created_at' => now()->subMinutes(100 - $i)]);
        }

        $this->assertCount(ActivityFeedQuery::PER_PAGE, $this->keysFor([]));
        $this->assertCount(1, $this->keysFor(['page' => 2]));
    }

    public function test_a_deleted_ticket_still_shows_its_reference_without_a_link(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create();
        $url = route('tickets.show', $ticket);
        $this->ticketRow($ticket);
        $ticket->delete();

        $this->get(route('activity.index', ['subject_type' => 'ticket']))->assertOk()
            ->assertSee($ticket->reference)
            ->assertDontSee('href="'.$url.'"', false);
    }

    public function test_an_unknown_filter_value_is_rejected(): void
    {
        $this->signIn('admin');

        $this->get(route('activity.index', ['event' => 'nope']))->assertSessionHasErrors('event');
    }
}
