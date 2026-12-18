<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\Team;
use App\Services\Operations\Work\TaskInsightService;
use App\Services\Operations\Work\TaskStatsService;
use App\Services\StatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The insight numbers cannot leak another team's work, and the creator-or-assignee / overdue / open rules have one meaning. */
class TaskInsightScopeTest extends TestCase
{
    use RefreshDatabase;

    private function insights(): TaskInsightService
    {
        return app(TaskInsightService::class);
    }

    private function queries(callable $work): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    // ------------------------------------------------------------ no viewer, no numbers

    public function test_the_readers_throw_without_a_viewer(): void
    {
        foreach (['backlogCard', 'health', 'workload'] as $reader) {
            try {
                $this->insights()->{$reader}();
                $this->fail("$reader answered without a viewer");
            } catch (\LogicException $e) {
                $this->assertStringContainsString('forViewer', $e->getMessage());
            }
        }
    }

    public function test_for_viewer_returns_a_new_service_and_leaves_the_original_without_a_viewer(): void
    {
        $base = $this->insights();
        $scoped = $base->forViewer($this->makeUser('admin'));

        $this->assertNotSame($base, $scoped);
        $this->assertSame(0, $scoped->health()['total']);
        $this->expectException(\LogicException::class);
        $base->health();
    }

    public function test_no_number_shows_another_teams_work(): void
    {
        $mine = Team::factory()->create();
        $other = Team::factory()->create();
        $member = $this->makeUser(null, $mine);
        $stranger = $this->makeUser(null, $other, ['name' => 'Stranger Elsewhere']);

        $own = Task::factory()->create(['team_id' => $mine->id, 'due_date' => now()->subDays(2)->toDateString(), 'priority' => 'critical']);
        $own->assignees()->attach($member);
        foreach (range(1, 3) as $i) {
            Task::factory()->create(['team_id' => $other->id, 'due_date' => now()->subDays(2)->toDateString(), 'priority' => 'critical'])->assignees()->attach($stranger);
        }

        $service = $this->insights()->forViewer($member);

        $this->assertSame(1, $service->backlogCard()['total']);
        $this->assertSame(1, $service->backlogCard()['critical']);
        $this->assertSame(1, $service->health()['total']);
        $this->assertSame(1, $service->health()['overdue']);
        $this->assertSame(['name' => $member->name], ['name' => $service->workload()['rows']->first()['name']]);
        $this->assertCount(1, $service->workload()['rows']);
        $this->assertSame(0, $service->workload()['unassigned']);

        $admin = $this->insights()->forViewer($this->makeUser('admin'));
        $this->assertSame(4, $admin->health()['total']);
        $this->assertCount(2, $admin->workload()['rows']);

        // Phase 2 removed the read-only client role: an operations member of the same team counts that team's work.
        $operations = $this->insights()->forViewer($this->makeUser('outsider', $mine));
        $this->assertSame(1, $operations->health()['total']);
        $this->assertSame(1, $operations->backlogCard()['total']);
        $this->assertCount(1, $operations->workload()['rows']);

        // somebody from a team with no work in this scenario still counts nothing
        $elsewhere = $this->insights()->forViewer($this->makeUser(null, Team::factory()->create()));
        $this->assertSame(0, $elsewhere->health()['total']);
        $this->assertSame(0, $elsewhere->backlogCard()['total']);
        $this->assertCount(0, $elsewhere->workload()['rows']);
    }

    // ------------------------------------------------------------ creator or assignee

    public function test_creator_or_assignee_is_the_same_rule_in_sql_and_in_php(): void
    {
        $team = Team::factory()->create();
        $other = Team::factory()->create();
        $me = $this->makeUser(null, $team);
        $somebody = $this->makeUser(null, $other);

        $created = Task::factory()->create(['team_id' => $other->id, 'created_by' => $me->id]);
        $assigned = Task::factory()->create(['team_id' => $other->id, 'created_by' => $somebody->id]);
        $assigned->assignees()->attach($me);
        $both = Task::factory()->create(['team_id' => $other->id, 'created_by' => $me->id]);
        $both->assignees()->attach($me);
        $neither = Task::factory()->create(['team_id' => $other->id, 'created_by' => $somebody->id]);
        $neither->assignees()->attach($somebody);

        $owned = Task::query()->ownedBy($me)->pluck('id')->all();

        foreach ([$created, $assigned, $both, $neither] as $task) {
            $fresh = Task::query()->find($task->id);
            $loaded = Task::query()->with('assignees')->find($task->id);
            $expected = in_array($task->id, $owned, true);

            $this->assertSame($expected, $fresh->isOwnedBy($me), "{$task->reference} (not loaded)");
            $this->assertSame($expected, $loaded->isOwnedBy($me), "{$task->reference} (loaded)");
            // Phase 2 no longer ties the policy to ownership: a member completes only what is assigned to them inside
            // their own team, which TaskVisibilityTest and the policy tests assert. What this test keeps is the pair
            // that must still agree, the SQL scope and the model's own check.
        }

        $this->assertEqualsCanonicalizing([$created->id, $assigned->id, $both->id], $owned);
    }

    public function test_the_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $team = Team::factory()->create();
        $me = $this->makeUser(null, $team);

        $measure = function () use ($me): array {
            return [
                $this->queries(fn () => Task::query()->visibleTo($me)->get()),
                $this->queries(fn () => Task::query()->with('assignees')->get()->each(fn (Task $t) => $me->can('update', $t))),
            ];
        };

        Task::factory()->create(['team_id' => $team->id])->assignees()->attach($me);
        $one = $measure();

        foreach (range(1, 9) as $i) {
            Task::factory()->create(['team_id' => $team->id])->assignees()->attach($me);
        }
        $ten = $measure();

        $this->assertSame($one, $ten, 'queries for 1 row vs 10 rows');
    }

    // ------------------------------------------------------------ overdue: SQL = PHP

    public function test_overdue_in_sql_and_in_php_agree_on_date_only_datetime_and_missing_due_dates(): void
    {
        $day = fn (int $offset): string => now()->addDays($offset)->toDateString();

        $cases = [
            'date, yesterday' => [$day(-1), true],
            'date, today' => [$day(0), false],
            'date, tomorrow' => [$day(1), false],
            'datetime, yesterday late evening' => [$day(-1).' 23:59:59', true],
            'datetime, today early morning' => [$day(0).' 00:00:01', false],
            'datetime, today late evening' => [$day(0).' 23:59:59', false],
            'datetime, tomorrow' => [$day(1).' 08:00:00', false],
            'null' => [null, false],
        ];

        $tasks = [];
        foreach ($cases as $label => [$raw]) {
            $task = Task::factory()->status(TaskStatus::InProgress)->create();
            DB::table('tasks')->where('id', $task->id)->update(['due_date' => $raw]); // the raw value, whatever its shape
            $tasks[$label] = $task->id;
        }

        $sql = Task::query()->overdue()->pluck('id')->all();

        foreach ($cases as $label => [, $expected]) {
            $php = Task::query()->find($tasks[$label])->isOverdue();

            $this->assertSame($expected, $php, "PHP: $label");
            $this->assertSame($expected, in_array($tasks[$label], $sql, true), "SQL: $label");
        }

        // the health card buckets use the same day boundaries
        $health = $this->insights()->forViewer($this->makeUser('admin'))->health();
        $this->assertSame(2, $health['overdue']);
        $this->assertSame(1, $health['no_deadline']);
    }

    public function test_a_draft_or_finished_task_is_never_overdue_in_sql_or_in_php(): void
    {
        foreach ([TaskStatus::Draft, TaskStatus::Completed, TaskStatus::Cancelled] as $status) {
            $task = Task::factory()->status($status)->create(['due_date' => now()->subDays(4)->toDateString()]);

            $this->assertFalse($task->isOverdue(), $status->value);
            $this->assertNotContains($task->id, Task::query()->overdue()->pluck('id')->all(), $status->value);
        }
    }

    // ------------------------------------------------------------ the counters agree

    public function test_the_two_task_counters_agree_with_drafts_and_cancelled_tasks_present(): void
    {
        $old = ['created_at' => now()->subDays(10)];
        $late = now()->subDays(2)->toDateString();

        Task::factory()->status(TaskStatus::ToDo)->create($old + ['due_date' => $late]);
        Task::factory()->status(TaskStatus::InProgress)->create($old);
        Task::factory()->status(TaskStatus::Draft)->create($old + ['due_date' => $late]);
        Task::factory()->status(TaskStatus::Cancelled)->create($old + ['due_date' => $late]);
        Task::factory()->status(TaskStatus::Completed)->create($old);
        Task::factory()->blocked()->create($old)->update(['blocked_at' => now()->subDays(9)]);

        $admin = $this->makeUser('admin');
        $global = app(StatsService::class)->tasks();
        $scoped = app(TaskStatsService::class)->for($admin);

        $this->assertSame($global, $scoped);
        $this->assertSame(3, $scoped['active']['value'], 'to do + in progress + blocked: no draft, no cancelled, no completed');
        $this->assertSame(1, $scoped['overdue']['value']);
        $this->assertSame(1, $scoped['blocked']['value']);
    }
}
