<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ActivityEvent;
use App\Enums\CompleteSprintMode;
use App\Enums\TaskStatus;
use App\Models\ActivityLog;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Services\OverviewService;
use App\Services\SprintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * One definition of Sprint Progress: drafts and cancelled tasks are listed but never counted, in the sprint page,
 * the dashboard card, the sprints list and the "complete sprint" dialog. Drafts also stay out of "unfinished" when a
 * sprint is completed. The report's Delivery Rate (Mona's area) is a different indicator and is not tested here.
 */
class SprintProgressTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
        $this->manager = $this->makeUser('projectManager', $this->team);
    }

    /** @param  array<string, int>  $counts  task status value => how many tasks to put in the sprint */
    private function sprintWith(array $counts): Sprint
    {
        $sprint = Sprint::factory()->active()->create(['team_id' => $this->team->id, 'start_date' => now()->subDays(5), 'end_date' => now()->addDays(8)]);

        foreach ($counts as $status => $how) {
            $this->tasks($sprint, TaskStatus::from($status), $how);
        }

        return $sprint;
    }

    /** @return list<Task> */
    private function tasks(Sprint $sprint, TaskStatus $status, int $how = 1, array $attributes = []): array
    {
        $made = [];

        for ($i = 0; $i < $how; $i++) {
            $factory = $status === TaskStatus::Blocked ? Task::factory()->blocked() : Task::factory()->status($status);
            $made[] = $factory->create($attributes + ['team_id' => $this->team->id, 'sprint_id' => $sprint->id]);
        }

        return $made;
    }

    /** @return array<string, mixed> */
    private function stats(Sprint $sprint): array
    {
        return app(SprintService::class)->overview($sprint)['stats'];
    }

    public function test_progress_leaves_drafts_and_cancelled_tasks_out_of_the_total_and_the_percentage(): void
    {
        $sprint = $this->sprintWith([
            'completed' => 2, 'in_progress' => 1, 'ready_for_review' => 1, 'to_do' => 1, 'blocked' => 1, 'draft' => 3, 'cancelled' => 2,
        ]);

        $overview = app(SprintService::class)->overview($sprint);
        $stats = $overview['stats'];

        $this->assertSame(6, $stats['total']);
        $this->assertSame(2, $stats['completed']);
        $this->assertSame(2, $stats['in_progress']);
        $this->assertSame(1, $stats['blocked']);
        $this->assertSame(1, $stats['not_started']);
        $this->assertSame(33, $stats['percent']);
        $this->assertSame(3, $stats['draft']);
        $this->assertSame(2, $stats['cancelled']);
        $this->assertCount(11, $overview['tasks'], 'the task list still shows every task, drafts and cancelled included');
    }

    public function test_the_status_buckets_add_up_to_the_total_for_every_task_status_in_the_system(): void
    {
        $sprint = $this->sprintWith(collect(TaskStatus::cases())->mapWithKeys(fn (TaskStatus $s): array => [$s->value => 1])->all());

        $stats = $this->stats($sprint);

        $this->assertSame(
            count(TaskStatus::cases()) - count(SprintService::excludedFromProgress()),
            $stats['total'],
            'a status added to TaskStatus later must either be counted or be listed in SprintService::excludedFromProgress()',
        );
        $this->assertSame($stats['total'], $stats['not_started'] + $stats['in_progress'] + $stats['blocked'] + $stats['completed']);
    }

    public function test_a_sprint_with_only_drafts_and_cancelled_tasks_has_no_progress_instead_of_a_wrong_one(): void
    {
        $stats = $this->stats($this->sprintWith(['draft' => 2, 'cancelled' => 2]));

        $this->assertSame(0, $stats['total']);
        $this->assertSame(0, $stats['percent']);
    }

    public function test_workload_and_overdue_ignore_drafts_and_cancelled_tasks(): void
    {
        $sprint = $this->sprintWith([]);
        $alex = User::factory()->create(['team_id' => $this->team->id]);
        $past = now()->subDays(3)->toDateString();

        foreach ([TaskStatus::Completed, TaskStatus::ToDo, TaskStatus::Draft, TaskStatus::Cancelled] as $status) {
            $this->tasks($sprint, $status, 1, ['due_date' => $past])[0]->assignees()->attach($alex);
        }

        $overview = app(SprintService::class)->overview($sprint);
        $row = $overview['workload']->first();

        $this->assertSame(2, $row['assigned']);
        $this->assertSame(1, $row['completed']);
        $this->assertSame(50, $row['percent']);
        $this->assertSame(1, $overview['stats']['overdue'], 'only the to-do task is overdue: not the completed, draft or cancelled ones');
    }

    public function test_completing_a_sprint_does_not_treat_drafts_as_unfinished_work(): void
    {
        $sprint = $this->sprintWith(['completed' => 1]);
        [$open] = $this->tasks($sprint, TaskStatus::InProgress);
        [$draft] = $this->tasks($sprint, TaskStatus::Draft);

        $summary = app(SprintService::class)->complete($sprint, CompleteSprintMode::Backlog, null, $this->manager);

        $this->assertSame(1, $summary['unfinished']);
        $this->assertNull($open->fresh()->sprint_id);
        $this->assertSame($sprint->id, $open->fresh()->carried_over_from_sprint_id);
        $this->assertSame($sprint->id, $draft->fresh()->sprint_id, 'a draft is not carried over: it stays in the sprint');
        $this->assertNull($draft->fresh()->carried_over_from_sprint_id);
        $this->assertDatabaseMissing('activity_logs', ['subject_id' => $draft->id, 'event' => 'moved_to_backlog']);
    }

    public function test_the_completion_dialog_shows_what_completing_will_really_do(): void
    {
        $sprint = $this->sprintWith(['completed' => 1, 'in_progress' => 1, 'cancelled' => 1, 'draft' => 2]);

        $preview = app(SprintService::class)->completionPreview($sprint);

        // v2: Cancelled is excluded from the total too (v1 expected 3). Intentional, see the v2 report.
        $this->assertSame(2, $preview['total']);
        $this->assertSame(1, $preview['completed']);
        $this->assertSame(1, $preview['cancelled']);
        $this->assertSame(2, $preview['draft']);
        $this->assertSame(5, $preview['total'] + $preview['cancelled'] + $preview['draft'], 'every task of the sprint is reported once: counted, cancelled or draft');
        $this->assertCount(1, $preview['unfinished']);
    }

    public function test_an_overdue_cancelled_task_is_not_overdue_in_the_sprint_list(): void
    {
        $sprint = $this->sprintWith(['to_do' => 1, 'in_progress' => 1]);
        $overdueBefore = app(SprintService::class)->paginate($this->manager, [])->getCollection()->firstWhere('id', $sprint->id)->overdue_tasks_count;

        $this->tasks($sprint, TaskStatus::Cancelled, 1, ['due_date' => now()->subDays(3)->toDateString()]);

        $overdueAfter = app(SprintService::class)->paginate($this->manager, [])->getCollection()->firstWhere('id', $sprint->id)->overdue_tasks_count;

        $this->assertSame($overdueBefore, $overdueAfter);
        $this->assertSame(0, $overdueAfter);
    }

    public function test_the_page_the_list_and_the_dialog_report_the_same_total(): void
    {
        $sprint = $this->sprintWith(['completed' => 2, 'to_do' => 1, 'in_progress' => 1, 'blocked' => 1, 'draft' => 2, 'cancelled' => 2]);
        $service = app(SprintService::class);

        $page = $service->overview($sprint)['stats']['total'];
        $dialog = $service->completionPreview($sprint)['total'];
        $list = $service->paginate($this->manager, [])->getCollection()->firstWhere('id', $sprint->id)->tasks_count;

        $this->assertSame(5, $page);
        $this->assertSame($page, $dialog);
        $this->assertSame($page, $list);
    }

    public function test_cancelling_a_sprint_does_not_move_drafts_to_the_backlog(): void
    {
        $sprint = $this->sprintWith(['completed' => 1]);
        [$open] = $this->tasks($sprint, TaskStatus::InProgress);
        [$draft] = $this->tasks($sprint, TaskStatus::Draft);
        $logsOf = fn (Task $t): int => ActivityLog::query()->where('subject_type', $t->getMorphClass())->where('subject_id', $t->id)->count();
        $draftLogsBefore = $logsOf($draft);

        app(SprintService::class)->cancel($sprint, $this->manager);

        $this->assertNull($open->fresh()->sprint_id);
        $this->assertSame($sprint->id, $open->fresh()->carried_over_from_sprint_id);
        $this->assertSame($sprint->id, $draft->fresh()->sprint_id, 'a draft stays in the cancelled sprint');
        $this->assertNull($draft->fresh()->carried_over_from_sprint_id);
        // Creating the draft already wrote its own "created" row (TaskObserver), so "no entry" means: cancel() added none.
        $this->assertSame($draftLogsBefore, $logsOf($draft), 'no activity-log entry for a move that does not happen');

        $log = ActivityLog::query()->where('subject_type', $sprint->getMorphClass())->where('subject_id', $sprint->id)->where('event', ActivityEvent::SprintCancelled->value)->firstOrFail();
        $this->assertSame(1, $log->properties['returned_to_backlog'], 'only the real in-progress task is reported as returned');
    }

    public function test_the_sprints_list_counters_follow_the_same_definition(): void
    {
        $sprint = $this->sprintWith(['completed' => 2, 'to_do' => 1, 'draft' => 2, 'cancelled' => 1]);
        $this->tasks($sprint, TaskStatus::Draft, 1, ['due_date' => now()->subDays(3)->toDateString()]);
        $this->tasks($sprint, TaskStatus::InProgress, 1, ['due_date' => now()->subDays(3)->toDateString()]);

        $row = app(SprintService::class)->paginate($this->manager, [])->getCollection()->firstWhere('id', $sprint->id);

        $this->assertSame(4, $row->tasks_count, '2 completed + 1 to do + 1 in progress');
        $this->assertSame(2, $row->completed_tasks_count);
        $this->assertSame(1, $row->overdue_tasks_count, 'an overdue draft is not overdue work');
    }

    public function test_the_dashboard_card_and_the_sprint_page_show_the_same_progress(): void
    {
        $sprint = $this->sprintWith(['completed' => 1, 'in_progress' => 2, 'draft' => 4, 'cancelled' => 1]);

        $card = app(OverviewService::class)->summary($this->manager)['sprint']['overview']['stats'];
        $page = app(SprintService::class)->overview($sprint, $this->manager)['stats'];

        $this->assertEquals($page, $card);
        $this->assertSame(3, $card['total']);
        $this->assertSame(33, $card['percent']);
    }

    public function test_the_sprint_page_renders_with_drafts_and_cancelled_tasks_in_it(): void
    {
        $sprint = $this->sprintWith(['completed' => 1, 'to_do' => 1, 'draft' => 1, 'cancelled' => 1]);

        $this->actingAs($this->manager)->get(route('sprints.show', $sprint))->assertOk()
            ->assertViewHas('overview', fn (array $overview): bool => $overview['stats']['total'] === 2 && $overview['stats']['percent'] === 50);
    }
}
