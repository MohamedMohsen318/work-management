<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\ReportService;
use App\Services\Reports\ReportFilters;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One assertion for each report key the older tests never touched. The clock is fixed at 2026-12-10 12:00. */
class ReportKeyCoverageTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private function at(string $moment): CarbonImmutable
    {
        return CarbonImmutable::parse($moment, (string) config('app.timezone'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo($this->at('2026-12-10 12:00:00'));
        $this->team = Team::factory()->create();
    }

    /** @param array<string, mixed> $more */
    private function filters(array $more = []): ReportFilters
    {
        return ReportFilters::fromArray($more + ['date_from' => '2026-12-01', 'date_to' => '2026-12-10', 'team_id' => $this->team->id]);
    }

    private function history(Ticket $ticket, TicketStatus $status, string $at): void
    {
        $ticket->activities()->create(['action' => 'status_changed', 'from_status' => null, 'to_status' => $status->value, 'to_workflow_owner' => $status->workflowOwner()?->value, 'created_at' => $this->at($at)]);
    }

    public function test_mention_response_is_the_minutes_to_the_mentioned_users_reply(): void
    {
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);
        $author = User::factory()->create();
        $user = User::factory()->create(['username' => 'sara.khalid']);
        TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id, 'body' => 'ping @sara.khalid', 'created_at' => $this->at('2026-12-05 10:00')]);
        TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $user->id, 'body' => 'on it', 'created_at' => $this->at('2026-12-05 10:30')]);

        $this->assertSame(['value' => 30, 'delta' => null], app(ReportService::class)->tickets($this->filters())['kpis']['mention_response']);
    }

    public function test_a_reply_on_a_task_is_not_a_reply_on_the_ticket(): void
    {
        // Phase 5 gives each subject its own comment table, so a task reply can never be mistaken for a ticket reply.
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);
        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $author = User::factory()->create();
        $user = User::factory()->create(['username' => 'sara.khalid']);
        TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $author->id, 'body' => 'ping @sara.khalid', 'created_at' => $this->at('2026-12-05 10:00')]);
        TaskComment::factory()->create(['task_id' => $task->id, 'author_id' => $user->id, 'body' => 'on it', 'created_at' => $this->at('2026-12-05 10:10')]);

        $this->assertSame(0, app(ReportService::class)->tickets($this->filters())['kpis']['mention_response']['value']);
    }

    public function test_responsible_action_is_the_minutes_to_the_first_status_change(): void
    {
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id, 'created_at' => $this->at('2026-12-05 08:00')]);
        $this->history($ticket, TicketStatus::Open, '2026-12-05 08:00');
        $this->history($ticket, TicketStatus::InProgress, '2026-12-05 08:45');

        $this->assertSame(['value' => 45, 'delta' => null], app(ReportService::class)->tickets($this->filters())['kpis']['responsible_action']);
    }

    public function test_time_kpis_are_average_hours_per_party_of_the_resolved_tickets(): void
    {
        $ticket = Ticket::factory()->resolved()->create(['team_id' => $this->team->id, 'created_at' => $this->at('2026-12-05 08:00'), 'resolved_at' => $this->at('2026-12-05 18:00')]);
        $this->history($ticket, TicketStatus::Open, '2026-12-05 08:00');
        $this->history($ticket, TicketStatus::InProgress, '2026-12-05 10:00');
        $this->history($ticket, TicketStatus::Resolved, '2026-12-05 18:00');

        $this->assertSame(
            ['tech' => ['value' => 8.0, 'delta' => null], 'operations' => ['value' => 2.0, 'delta' => null], 'customer' => ['value' => 0.0, 'delta' => null]],
            app(ReportService::class)->tickets($this->filters())['time_kpis'],
        );
    }

    public function test_velocity_lists_the_teams_sprints_with_committed_and_completed(): void
    {
        $alpha = Sprint::factory()->completed()->create(['team_id' => $this->team->id, 'name' => 'Alpha', 'start_date' => '2026-11-16', 'end_date' => '2026-11-29']);
        $beta = Sprint::factory()->active()->create(['team_id' => $this->team->id, 'name' => 'Beta', 'start_date' => '2026-12-07', 'end_date' => '2026-12-20']);
        Task::factory()->status(TaskStatus::Completed)->create(['team_id' => $this->team->id, 'sprint_id' => $alpha->id]);
        Task::factory()->status(TaskStatus::Completed)->create(['team_id' => $this->team->id, 'sprint_id' => $beta->id]);
        Task::factory()->create(['team_id' => $this->team->id, 'sprint_id' => $beta->id]);

        $this->assertSame(
            ['labels' => ['Alpha', 'Beta'], 'completed' => [1, 1], 'committed' => [1, 2]],
            app(ReportService::class)->sprints(ReportFilters::fromArray(['sprint_id' => $beta->id]))['velocity'],
        );
    }

    public function test_completion_trend_is_the_completed_share_of_the_tasks_created_so_far(): void
    {
        Task::factory()->status(TaskStatus::Completed)->create(['team_id' => $this->team->id, 'created_at' => $this->at('2026-12-07 08:00'), 'completed_at' => $this->at('2026-12-09 12:00')]);

        $trend = app(ReportService::class)->tasks($this->filters(['date_from' => '2026-12-08', 'date_to' => '2026-12-10']))['completion_trend'];

        $this->assertCount(3, $trend['labels']);
        $this->assertSame([0.0, 100.0, 100.0], $trend['values']);
    }

    public function test_backlog_vs_sprint_counts_the_open_tasks_at_both_ends_of_the_period(): void
    {
        $sprint = Sprint::factory()->active()->create(['team_id' => $this->team->id]);
        Task::factory()->create(['team_id' => $this->team->id, 'created_at' => $this->at('2026-11-20 08:00')]);
        Task::factory()->create(['team_id' => $this->team->id, 'sprint_id' => $sprint->id, 'created_at' => $this->at('2026-11-20 08:00')]);
        Task::factory()->create(['team_id' => $this->team->id, 'sprint_id' => $sprint->id, 'created_at' => $this->at('2026-12-05 08:00')]);

        $bvs = app(ReportService::class)->tasks($this->filters())['backlog_vs_sprint'];

        $this->assertSame([1, 1], $bvs['backlog']);
        $this->assertSame([1, 2], $bvs['sprint']);
    }

    public function test_work_by_priority_lists_every_priority_with_its_task_count(): void
    {
        foreach (['high', 'high', 'low'] as $priority) {
            Task::factory()->create(['team_id' => $this->team->id, 'priority' => $priority, 'created_at' => $this->at('2026-12-05 08:00')]);
        }

        $byPriority = app(ReportService::class)->tasks($this->filters())['work_by_priority'];

        $this->assertSame(
            ['critical' => 0, 'high' => 2, 'medium' => 0, 'low' => 1],
            collect($byPriority)->mapWithKeys(fn (array $p): array => [$p['priority']->value => $p['value']])->all(),
        );
        $this->assertSame(Priority::cases(), array_column($byPriority, 'priority'));
    }
}
