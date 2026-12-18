<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Services\Activity\ActivityRecorder;
use App\Services\Activity\Timeline;
use App\Services\Operations\Work\SprintService;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** Sprint Progress arithmetic, without a database: tasks and assignees are built in memory. */
class SprintProgressRulesTest extends TestCase
{
    private function service(): SprintService
    {
        return new SprintService(app(ActivityRecorder::class), new Timeline);
    }

    /** @param  list<TaskStatus>  $statuses
     * @return Collection<int, Task>
     */
    private function tasks(array $statuses, ?User $assignee = null): Collection
    {
        return collect($statuses)->map(function (TaskStatus $status) use ($assignee): Task {
            $task = (new Task)->forceFill(['status' => $status, 'due_date' => null]);
            $task->setRelation('assignees', collect($assignee ? [$assignee] : []));

            return $task;
        });
    }

    public function test_only_drafts_and_cancelled_tasks_are_left_out_of_progress(): void
    {
        $this->assertEqualsCanonicalizing([TaskStatus::Draft, TaskStatus::Cancelled], SprintService::excludedFromProgress());
    }

    public function test_percent_is_completed_over_counted_tasks_and_rounds_to_a_whole_number(): void
    {
        $stats = $this->service()->progress($this->tasks([
            TaskStatus::Completed, TaskStatus::ToDo, TaskStatus::InProgress, TaskStatus::Draft, TaskStatus::Draft, TaskStatus::Cancelled,
        ]))['stats'];

        $this->assertSame(3, $stats['total']);
        $this->assertSame(33, $stats['percent']);
        $this->assertSame(2, $stats['draft']);
        $this->assertSame(1, $stats['cancelled']);
    }

    public function test_ready_for_review_counts_as_in_progress_and_blocked_has_its_own_bucket(): void
    {
        $stats = $this->service()->progress($this->tasks([TaskStatus::ReadyForReview, TaskStatus::InProgress, TaskStatus::Blocked, TaskStatus::ToDo, TaskStatus::Completed]))['stats'];

        $this->assertSame(2, $stats['in_progress']);
        $this->assertSame(1, $stats['blocked']);
        $this->assertSame(1, $stats['not_started']);
        $this->assertSame($stats['total'], $stats['not_started'] + $stats['in_progress'] + $stats['blocked'] + $stats['completed']);
    }

    public function test_no_counted_tasks_means_zero_percent_not_a_division_error(): void
    {
        $this->assertSame(0, $this->service()->progress($this->tasks([TaskStatus::Draft, TaskStatus::Cancelled]))['stats']['percent']);
        $this->assertSame(0, $this->service()->progress(collect())['stats']['percent']);
    }

    public function test_workload_counts_only_the_assignee_s_counted_tasks(): void
    {
        $alex = (new User)->forceFill(['id' => 7, 'name' => 'Alex']);

        $row = $this->service()->progress($this->tasks([TaskStatus::Completed, TaskStatus::ToDo, TaskStatus::Draft, TaskStatus::Cancelled], $alex))['workload']->first();

        $this->assertSame(2, $row['assigned']);
        $this->assertSame(50, $row['percent']);
    }
}
