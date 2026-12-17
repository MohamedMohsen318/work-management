<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\ActivityEvent;
use App\Models\ActivityLog;
use App\Models\Ticket;
use App\Services\Reports\ActivityLogQuery;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogPageTest extends TestCase
{
    use RefreshDatabase;

    private function log(array $attributes = []): ActivityLog
    {
        return ActivityLog::query()->create($attributes + ['event' => ActivityEvent::Created]);
    }

    /** @return list<int> */
    private function idsFor(array $filters): array
    {
        return $this->get(route('activity.index', $filters))->assertOk()->viewData('logs')->getCollection()->pluck('id')->all();
    }

    /**
     * The log is no longer an owner-only page (UserPolicy::viewActivityLog: every role reads it). It used to assert
     * that a manager and a member were refused; the replacement is that all five roles open it.
     */
    public function test_every_role_can_open_the_log(): void
    {
        foreach (['admin', 'projectManager', 'outsider', null] as $state) {
            $this->signIn($state);
            $this->get(route('activity.index'))->assertOk();
        }
    }

    public function test_it_filters_by_event_user_and_item_type(): void
    {
        $admin = $this->signIn('admin');
        $other = $this->makeUser();
        ActivityLog::query()->delete();
        $created = $this->log(['causer_id' => $admin->id, 'subject_type' => 'ticket', 'subject_id' => 1]);
        $role = $this->log(['causer_id' => $other->id, 'subject_type' => 'user', 'subject_id' => $other->id, 'event' => ActivityEvent::RoleChanged, 'properties' => ['from' => 'team_member', 'to' => 'admin']]);

        $this->assertSame([$role->id], $this->idsFor(['event' => 'role_changed']));
        $this->assertSame([$created->id], $this->idsFor(['causer_id' => $admin->id]));
        $this->assertSame([$created->id], $this->idsFor(['subject_type' => 'ticket']));
    }

    public function test_dates_are_cairo_days(): void
    {
        $this->signIn('admin');
        ActivityLog::query()->delete();
        // 00:30 in Cairo is still the previous day in UTC.
        $at = CarbonImmutable::parse('2026-03-02 00:30:00', 'Africa/Cairo')->setTimezone(config('app.timezone'));
        $log = $this->log(['created_at' => $at->format('Y-m-d H:i:s')]);

        $this->assertSame([$log->id], $this->idsFor(['date_from' => '2026-03-02', 'date_to' => '2026-03-02']));
        $this->assertSame([], $this->idsFor(['date_to' => '2026-03-01']));
    }

    public function test_it_is_paginated_newest_first(): void
    {
        $this->signIn('admin');
        ActivityLog::query()->delete();
        foreach (range(1, ActivityLogQuery::PER_PAGE + 1) as $i) {
            $this->log(['created_at' => now()->subMinutes(100 - $i)]);
        }

        $this->assertCount(ActivityLogQuery::PER_PAGE, $this->idsFor([]));
        $this->assertCount(1, $this->idsFor(['page' => 2]));
    }

    public function test_a_deleted_ticket_still_shows_its_reference_without_a_link(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create();
        $url = route('tickets.show', $ticket);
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
