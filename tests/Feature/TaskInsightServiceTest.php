<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Services\Operations\Work\TaskInsightService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskInsightServiceTest extends TestCase
{
    use RefreshDatabase;

    private TaskInsightService $insights;

    protected function setUp(): void
    {
        parent::setUp();

        // An admin sees every task, so these tests read the raw numbers; the scoping itself is TaskInsightScopeTest.
        $this->insights = app(TaskInsightService::class)->forViewer($this->makeUser('admin'));
    }

    private function task(?string $due, TaskStatus $status = TaskStatus::ToDo, array $attributes = []): Task
    {
        return Task::factory()->status($status)->create(['due_date' => $due] + $attributes);
    }

    // ------------------------------------------------------------------ backlog card

    public function test_backlog_card_matches_the_backlog_page_and_counts_drafts_separately(): void
    {
        $team = Team::factory()->create();
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);

        Task::factory()->create(['team_id' => $team->id, 'priority' => 'critical']);
        $assigned = Task::factory()->create(['team_id' => $team->id, 'priority' => 'low']);
        $assigned->assignees()->attach($this->makeUser(team: $team));
        Task::factory()->status(TaskStatus::Draft)->create(['team_id' => $team->id, 'priority' => 'low']);
        Task::factory()->status(TaskStatus::Completed)->create(['team_id' => $team->id]);
        Task::factory()->create(['team_id' => $team->id, 'sprint_id' => $sprint->id]);

        $card = $this->insights->backlogCard();

        $this->assertSame(3, $card['total'], 'two open backlog tasks + one draft');
        $this->assertSame(1, $card['drafts']);
        $this->assertSame(1, $card['critical']);
        $this->assertSame(2, $card['unassigned']);
        $this->assertSame(0, $card['overdue']);
    }

    // ------------------------------------------------------------------ health card

    public function test_health_buckets_and_their_boundaries(): void
    {
        $this->task(now()->subDay()->toDateString());                 // overdue
        $this->task(now()->toDateString());                           // today: soon
        $this->task(now()->addDays(TaskInsightService::SOON_DAYS)->toDateString());     // last day of "soon"
        $this->task(now()->addDays(TaskInsightService::SOON_DAYS + 1)->toDateString()); // on time
        $this->task(null);                                            // no deadline

        $health = $this->insights->health();

        $this->assertSame(1, $health['overdue']);
        $this->assertSame(2, $health['soon']);
        $this->assertSame(1, $health['on_time']);
        $this->assertSame(1, $health['no_deadline']);
        $this->assertSame(5, $health['total']);
        $this->assertSame(25, $health['overdue_percent'], '1 of the 4 tasks that have a deadline');
    }

    public function test_health_ignores_finished_cancelled_and_draft_tasks(): void
    {
        $late = now()->subDays(5)->toDateString();
        $this->task($late, TaskStatus::Completed);
        $this->task($late, TaskStatus::Cancelled);
        $this->task($late, TaskStatus::Draft);
        $this->task($late, TaskStatus::Blocked);

        $health = $this->insights->health();

        $this->assertSame(1, $health['overdue'], 'only the blocked task is real open work');
        $this->assertSame(1, $health['total']);
    }

    public function test_health_with_no_tasks_is_all_zero_and_healthy(): void
    {
        $health = $this->insights->health();

        $this->assertSame(['on_time' => 0, 'soon' => 0, 'overdue' => 0, 'no_deadline' => 0, 'total' => 0, 'overdue_percent' => 0, 'level' => 'healthy', 'long_stalled' => 0], $health);
    }

    public function test_health_is_at_risk_from_exactly_twenty_percent_overdue(): void
    {
        $this->task(now()->subDay()->toDateString());
        foreach (range(1, 4) as $i) {
            $this->task(now()->addDays(10)->toDateString());
        }

        $this->assertSame('at_risk', $this->insights->health()['level'], '1 of 5 = 20%');

        $this->task(now()->addDays(10)->toDateString());

        $this->assertSame('healthy', $this->insights->health()['level'], '1 of 6 is under 20%');
    }

    public function test_tasks_without_a_deadline_do_not_dilute_the_overdue_share(): void
    {
        $this->task(now()->subDay()->toDateString());
        foreach (range(1, 4) as $i) {
            $this->task(now()->addDays(10)->toDateString());
        }
        foreach (range(1, 20) as $i) {
            $this->task(null);
        }

        $this->assertSame('at_risk', $this->insights->health()['level']);
    }

    public function test_long_stalled_counts_blocked_sprint_tasks_older_than_the_limit(): void
    {
        $sprint = Sprint::factory()->active()->create();
        $old = Task::factory()->blocked()->create(['team_id' => $sprint->team_id, 'sprint_id' => $sprint->id]);
        $old->update(['blocked_at' => now()->subDays(TaskInsightService::LONG_STALLED_DAYS + 1)]);
        $recent = Task::factory()->blocked()->create(['team_id' => $sprint->team_id, 'sprint_id' => $sprint->id]);
        $recent->update(['blocked_at' => now()->subDays(TaskInsightService::LONG_STALLED_DAYS - 4)]);
        $inBacklog = Task::factory()->blocked()->create();
        $inBacklog->update(['blocked_at' => now()->subDays(60)]);

        $this->assertSame(1, $this->insights->health()['long_stalled']);
    }

    // ------------------------------------------------------------------ workload

    public function test_workload_counts_open_work_per_active_person_and_flags_overload(): void
    {
        $team = Team::factory()->create();
        $heavy = $this->makeUser(team: $team, attributes: ['name' => 'Heavy Hana']);
        $busy = $this->makeUser(team: $team, attributes: ['name' => 'Busy Bassem']);
        $calm = $this->makeUser(team: $team, attributes: ['name' => 'Calm Cara']);
        $inactive = $this->makeUser(team: $team, attributes: ['name' => 'Gone Gus', 'is_active' => false]);

        $this->task(null, TaskStatus::InProgress, ['points' => TaskInsightService::OVERLOAD_POINTS + 1])->assignees()->attach($heavy);

        foreach (range(1, TaskInsightService::WIP_LIMIT + 1) as $i) {
            $this->task(null, TaskStatus::InProgress)->assignees()->attach($busy);
        }

        $this->task(now()->subDay()->toDateString(), TaskStatus::ToDo, ['points' => 2])->assignees()->attach($calm);
        $this->task(null, TaskStatus::ToDo, ['points' => 2])->assignees()->attach($calm);
        $this->task(null, TaskStatus::Blocked)->assignees()->attach($calm);
        $this->task(null, TaskStatus::Completed, ['points' => 10])->assignees()->attach($calm);
        $this->task(null, TaskStatus::Draft, ['points' => 10])->assignees()->attach($calm);
        $this->task(null, TaskStatus::ToDo)->assignees()->attach($inactive);

        $this->task(null);                              // unassigned, counted
        $this->task(null);                              // unassigned, counted
        $this->task(null, TaskStatus::Draft);           // unassigned draft, ignored
        $this->task(null, TaskStatus::Completed);       // unassigned finished, ignored

        $workload = $this->insights->workload();
        $rows = $workload['rows']->keyBy('name');

        $this->assertSame(['Heavy Hana', 'Calm Cara', 'Busy Bassem'], $workload['rows']->pluck('name')->all(), 'biggest load first, inactive people left out');

        $this->assertSame(21, $rows['Heavy Hana']['points']);
        $this->assertTrue($rows['Heavy Hana']['overloaded'], 'too many points');

        $this->assertSame(4, $rows['Busy Bassem']['in_progress']);
        $this->assertTrue($rows['Busy Bassem']['overloaded'], 'too many tasks in progress');

        $this->assertSame(3, $rows['Calm Cara']['open']);
        $this->assertSame(1, $rows['Calm Cara']['blocked']);
        $this->assertSame(1, $rows['Calm Cara']['overdue']);
        $this->assertSame(5, $rows['Calm Cara']['points']);
        $this->assertFalse($rows['Calm Cara']['overloaded']);

        $this->assertSame(2, $workload['unassigned']);
    }

    public function test_a_task_with_two_assignees_counts_for_both(): void
    {
        $team = Team::factory()->create();
        $a = $this->makeUser(team: $team, attributes: ['name' => 'Ann']);
        $b = $this->makeUser(team: $team, attributes: ['name' => 'Ben']);
        $shared = $this->task(null);
        $shared->assignees()->attach([$a->id, $b->id]);

        $rows = $this->insights->workload()['rows'];

        $this->assertCount(2, $rows);
        $this->assertSame([1, 1], $rows->pluck('open')->all());
    }

    public function test_workload_ignores_soft_deleted_tasks(): void
    {
        $user = $this->makeUser(attributes: ['name' => 'Dana']);
        $task = $this->task(null);
        $task->assignees()->attach($user);
        $task->delete();

        $workload = $this->insights->workload();

        $this->assertCount(0, $workload['rows']);
        $this->assertSame(0, $workload['unassigned']);
    }
}
