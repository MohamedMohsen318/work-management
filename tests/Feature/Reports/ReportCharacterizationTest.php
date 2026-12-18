<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Reports\AchievementCounts;
use App\Services\Reports\ReportFilters;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/**
 * Pins what the three reports and the achievement figures answer for one fixed data set (clock: 2026-12-10 12:00,
 * period 2026-11-11 .. 2026-12-10). Written against the service as it was before the split into TicketReport,
 * TaskReport and SprintReport, and not to be edited when those change: translated labels are left out on purpose.
 */
class ReportCharacterizationTest extends TestCase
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

    private function filters(): ReportFilters
    {
        return ReportFilters::fromArray(['date_from' => '2026-11-11', 'date_to' => '2026-12-10', 'team_id' => $this->team->id]);
    }

    private function ticket(string $created, ?string $resolved = null, TicketStatus $status = TicketStatus::Open): Ticket
    {
        return Ticket::factory()->create([
            'team_id' => $this->team->id, 'created_at' => $this->at($created), 'priority' => 'low',
            'status' => $resolved ? TicketStatus::Resolved : $status, 'resolved_at' => $resolved ? $this->at($resolved) : null,
        ]);
    }

    private function task(string $created, TaskStatus $status, ?string $completed = null, string $due = '2026-12-20', string $priority = 'low'): Task
    {
        return Task::factory()->status($status)->create([
            'team_id' => $this->team->id, 'created_at' => $this->at($created), 'completed_at' => $completed ? $this->at($completed) : null,
            'due_date' => $due, 'priority' => $priority,
        ]);
    }

    public function test_the_ticket_report(): void
    {
        $this->ticket('2026-12-01 10:00');
        $this->ticket('2026-12-02 09:00', '2026-12-04 09:00');
        $this->ticket('2026-12-08 08:00', null, TicketStatus::InProgress);
        $this->ticket('2026-11-20 08:00', '2026-12-09 09:00');
        $this->ticket('2026-11-01 08:00', '2026-11-05 08:00');   // previous period
        $this->ticket('2026-10-20 08:00');                       // previous period, still open
        $this->ticket('2026-09-01 08:00', '2026-12-03 09:00');   // created long ago, resolved in the period
        $this->ticket('2026-12-05 08:00', null, TicketStatus::Draft);

        $r = app(ReportService::class)->tickets($this->filters());
        $k = $r['kpis'];

        $this->assertSame(['value' => 4, 'delta' => '+100%'], $k['created']);
        $this->assertSame(['value' => 3, 'delta' => '+200%'], $k['resolved']);
        $this->assertSame(['value' => 75.0, 'delta' => '+25.0 pp'], $k['resolution_rate']);
        $this->assertSame(['value' => 3, 'delta' => '+50%'], $k['pending']);
        $this->assertSame(['value' => 0, 'delta' => null], $k['mention_response']);
        $this->assertSame(['value' => 0, 'delta' => null], $k['responsible_action']);
        $this->assertSame(['tech' => 0.0, 'operations' => 0.0, 'customer' => 0.0], $r['time_by_owner']);

        $series = $r['created_vs_resolved'];
        $created = $resolved = array_fill(0, 30, 0);
        foreach ([9, 20, 21, 27] as $i) { // Nov 20, Dec 1, Dec 2, Dec 8
            $created[$i] = 1;
        }
        foreach ([22, 23, 28] as $i) { // Dec 3, Dec 4, Dec 9
            $resolved[$i] = 1;
        }
        $this->assertCount(30, $series['labels']);
        $this->assertSame($created, $series['created']);
        $this->assertSame($resolved, $series['resolved']);

        $this->assertSame(4, $r['status_distribution']['total']);
        $this->assertSame(
            [['resolved', 2, 50.0], ['open', 1, 25.0], ['in_progress', 1, 25.0]],
            array_map(fn (array $i): array => [$i['status']->value, $i['value'], $i['percent']], $r['status_distribution']['items']),
        );
        $this->assertSame([0, 1, 0, 1, 1], array_column($r['aging'], 'count'));
    }

    public function test_the_task_report(): void
    {
        $this->task('2026-12-01 08:00', TaskStatus::Completed, '2026-12-05 08:00', priority: 'high');
        $this->task('2026-12-03 08:00', TaskStatus::Completed, '2026-12-07 08:00');
        $this->task('2026-12-05 08:00', TaskStatus::InProgress, null, '2026-12-08', 'high');   // overdue
        $this->task('2026-12-06 08:00', TaskStatus::ToDo);
        $this->task('2026-12-06 08:00', TaskStatus::Blocked, null, '2026-12-20', 'medium');
        $this->task('2026-10-20 08:00', TaskStatus::Completed, '2026-11-02 08:00');            // previous period
        $this->task('2026-12-02 08:00', TaskStatus::Draft);

        $r = app(ReportService::class)->tasks($this->filters());
        $k = $r['kpis'];

        $this->assertSame(['value' => 5, 'delta' => '+400%'], $k['created']);
        $this->assertSame(['value' => 2, 'delta' => '+100%'], $k['completed']);
        $this->assertSame(['value' => 40.0, 'delta' => '-60.0 pp'], $k['completion_rate']);
        $this->assertSame(['value' => 1, 'delta' => '+0%'], $k['blocked']);
        $this->assertSame(['value' => 1, 'delta' => null], $k['overdue']);
        $this->assertSame(['value' => 4.0, 'delta' => '-9.0'], $k['cycle_time']);

        $slices = [];
        foreach ($r['status_distribution']['items'] as $i) {
            $slices[$i['key']] = [$i['value'], $i['percent']];
        }
        ksort($slices);
        $this->assertSame(5, $r['status_distribution']['total']);
        $this->assertSame(['blocked' => [1, 20.0], 'completed' => [2, 40.0], 'overdue' => [1, 20.0], 'to_do' => [1, 20.0]], $slices);

        $this->assertSame(
            ['critical' => 0, 'high' => 2, 'medium' => 1, 'low' => 2],
            collect($r['work_by_priority'])->mapWithKeys(fn (array $p): array => [$p['priority']->value => $p['value']])->all(),
        );
        $this->assertSame(['completed' => 0, 'remaining' => 0, 'total' => 0, 'percent' => 0.0], $r['checklist']);
        $this->assertSame([0, 3], $r['backlog_vs_sprint']['backlog']);
        $this->assertSame([0, 0], $r['backlog_vs_sprint']['sprint']);
        $this->assertCount(2, $r['backlog_vs_sprint']['labels']);
        $this->assertCount(10, $r['completion_trend']['labels']);
        $this->assertSame([100.0, 100.0, 100.0, 100.0, 100.0, 100.0, 100.0, 50.0, 50.0, 50.0], $r['completion_trend']['values']);
    }

    public function test_the_sprint_report(): void
    {
        $previous = Sprint::factory()->completed()->create(['team_id' => $this->team->id, 'name' => 'Alpha', 'start_date' => '2026-11-16', 'end_date' => '2026-11-29', 'completed_at' => $this->at('2026-11-29 18:00')]);
        $sprint = Sprint::factory()->active()->create(['team_id' => $this->team->id, 'name' => 'Beta', 'start_date' => '2026-12-07', 'end_date' => '2026-12-20']);

        Task::factory()->status(TaskStatus::Completed)->create(['team_id' => $this->team->id, 'sprint_id' => $previous->id, 'completed_at' => $this->at('2026-11-25 10:00')]);
        Task::factory()->status(TaskStatus::Completed)->create(['team_id' => $this->team->id, 'sprint_id' => $sprint->id, 'completed_at' => $this->at('2026-12-08 10:00')]);
        Task::factory()->status(TaskStatus::Completed)->create(['team_id' => $this->team->id, 'sprint_id' => $sprint->id, 'completed_at' => $this->at('2026-12-09 10:00')]);
        Task::factory()->status(TaskStatus::InProgress)->create(['team_id' => $this->team->id, 'sprint_id' => $sprint->id]);
        Task::factory()->blocked()->create(['team_id' => $this->team->id, 'sprint_id' => $sprint->id]);
        Task::factory()->create(['team_id' => $this->team->id, 'sprint_id' => $sprint->id, 'carried_over_from_sprint_id' => $previous->id]);

        $r = app(ReportService::class)->sprints(ReportFilters::fromArray(['sprint_id' => $sprint->id]));
        $k = $r['kpis'];

        $this->assertSame($sprint->id, $r['sprint']->id);
        $this->assertSame($previous->id, $r['compare']->id);
        $this->assertSame(['value' => 5, 'delta' => '+150%', 'previous' => 2], $k['committed']);
        $this->assertSame(['value' => 2, 'delta' => '+100%', 'previous' => 1], $k['completed']);
        $this->assertSame(['value' => 40.0, 'delta' => '-10.0 pp', 'previous' => 50.0], $k['completion_rate']);
        $this->assertSame(['value' => 0, 'delta' => '-100%', 'previous' => 1], $k['carried']);
        $this->assertSame(['value' => 1, 'delta' => null, 'previous' => 0], $k['blocked']);
        $this->assertSame(['value' => 0.0, 'delta' => null, 'previous' => 0.0], $k['checklist']);

        $this->assertSame(['labels' => ['Alpha', 'Beta'], 'completed' => [1, 2], 'committed' => [2, 5]], $r['velocity']);
        $this->assertSame(['done' => 2, 'total' => 5, 'percent' => 40.0], $r['current']);
        $this->assertSame(['percent' => 100.0, 'done' => 5, 'total' => 5, 'on_track' => true], $r['forecast']);
        $this->assertCount(14, $r['burndown']['labels']);
        $this->assertSame([5, 4, 3, 3], $r['burndown']['actual']);
        $this->assertEquals(5.0, $r['burndown']['ideal'][0]);
        $this->assertEquals(0.0, $r['burndown']['ideal'][13]);
        $this->assertCount(0, $r['carry_over']);
    }

    public function test_achievement_for_7_and_30_days(): void
    {
        $user = User::factory()->create(['team_id' => $this->team->id, 'name' => 'Mona']);

        $a1 = Ticket::factory()->resolved()->create(['team_id' => $this->team->id, 'resolved_at' => $this->at('2026-12-09 10:00'), 'due_date' => $this->at('2026-12-12 00:00')]);
        $a2 = Ticket::factory()->resolved()->create(['team_id' => $this->team->id, 'resolved_at' => $this->at('2026-11-20 10:00')]);
        $a3 = $this->task('2026-12-01 08:00', TaskStatus::Completed, '2026-12-08 10:00', '2026-12-07');
        $a4 = $this->task('2026-11-12 08:00', TaskStatus::Completed, '2026-11-15 10:00');
        $user->assignedTickets()->attach([$a1->id, $a2->id]);
        $user->assignedTasks()->attach([$a3->id, $a4->id]);

        $counts = app(AchievementCounts::class)->forUsers([$user->id])[$user->id];
        $this->assertSame(['tickets' => 1, 'tasks' => 1, 'total' => 2], $counts[7]);
        $this->assertSame(['tickets' => 2, 'tasks' => 2, 'total' => 4], $counts[30]);

        $this->actingAs($user);
        foreach ([7 => [1, 1, '50%', 0], 30 => [2, 2, '75%', 0]] as $days => [$tickets, $tasks, $onTime, $previous]) {
            $summary = $this->exportedSummary($user, $days);

            $this->assertSame($tickets, $summary['Tickets completed'], "{$days} days");
            $this->assertSame($tasks, $summary['Tasks completed'], "{$days} days");
            $this->assertSame($onTime, $summary['On-time rate'], "{$days} days");
            $this->assertSame($previous, $summary['Completed in previous period'], "{$days} days");
        }
    }

    /** @return array<string, int|string> label => value, read from the first sheet of the exported Excel file */
    private function exportedSummary(User $user, int $days): array
    {
        $response = $this->get(route('reports.achievement.export', ['user' => $user, 'format' => 'xlsx', 'days' => $days]))->assertOk();
        $summary = [];
        $reader = new Reader;
        $reader->open($response->baseResponse->getFile()->getPathname());

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells = $row->toArray();
                $summary[(string) $cells[0]] = $cells[1] ?? null;
            }

            break;
        }

        $reader->close();

        return $summary;
    }
}
