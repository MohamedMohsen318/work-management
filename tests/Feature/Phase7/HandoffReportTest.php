<?php

declare(strict_types=1);

namespace Tests\Feature\Phase7;

use App\Enums\TicketActivityAction;
use App\Enums\TicketStatus;
use App\Enums\WorkflowOwner;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\Reports\ReportFilters;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The handoff report (phase 7): the time each ticket sat with each workflow owner and each team. */
class HandoffReportTest extends TestCase
{
    use RefreshDatabase;

    private Team $operations;

    private Team $technical;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operations = Team::factory()->operations()->create(['name' => 'Operations']);
        $this->technical = Team::factory()->technical()->create(['name' => 'Technical']);
        $this->owner = $this->makeUser('owner', $this->operations);
    }

    public function test_the_time_in_each_owner_and_team_comes_from_the_activity_rows(): void
    {
        $ticket = Ticket::factory()->create([
            'team_id' => $this->operations->id,
            'created_by' => $this->owner->id,
            'status' => TicketStatus::InProgress,
        ]);

        TicketActivity::query()->create([
            'ticket_id' => $ticket->id,
            'actor_id' => $this->owner->id,
            'action' => TicketActivityAction::Created,
            'to_status' => TicketStatus::Open,
            'to_workflow_owner' => WorkflowOwner::Operations,
            'to_team_id' => $this->operations->id,
            'created_at' => now()->subHours(3),
        ]);

        TicketActivity::query()->create([
            'ticket_id' => $ticket->id,
            'actor_id' => $this->owner->id,
            'action' => TicketActivityAction::StatusChanged,
            'from_status' => TicketStatus::Open,
            'to_status' => TicketStatus::InProgress,
            'from_workflow_owner' => WorkflowOwner::Operations,
            'to_workflow_owner' => WorkflowOwner::Tech,
            'from_team_id' => $this->operations->id,
            'to_team_id' => $this->technical->id,
            'created_at' => now()->subHour(),
        ]);

        $report = app(ReportService::class)->handoffs(
            ReportFilters::between(CarbonImmutable::now()->subDays(29), CarbonImmutable::now()),
            $this->owner,
        );

        $this->assertSame(1, $report['tickets']);
        $this->assertSame(2.0, $report['by_owner']['operations']);
        $this->assertSame(1.0, $report['by_owner']['tech']);

        $teams = collect($report['by_team'])->keyBy('name');
        $this->assertSame(2.0, $teams['Operations']['hours']);
        $this->assertSame(1.0, $teams['Technical']['hours']);
    }

    public function test_a_ticket_with_no_activity_in_the_period_is_left_out(): void
    {
        $old = Ticket::factory()->create([
            'team_id' => $this->operations->id,
            'created_by' => $this->owner->id,
            'created_at' => now()->subDays(60),
        ]);

        // The observer writes a "created" row at creation time; the ticket is old, so its rows are old too.
        TicketActivity::query()->where('ticket_id', $old->id)->update(['created_at' => now()->subDays(60)]);

        $report = app(ReportService::class)->handoffs(
            ReportFilters::between(CarbonImmutable::now()->subDays(29), CarbonImmutable::now()),
            $this->owner,
        );

        $this->assertSame(0, $report['tickets']);
        $this->assertSame([], $report['by_team']);
    }

    public function test_the_page_renders(): void
    {
        $this->actingAs($this->owner)->get(route('reports.handoffs'))->assertOk();
    }
}
