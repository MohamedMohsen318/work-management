<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TaskStatus;
use App\Models\Task;
use Tests\TestCase;

/** One vocabulary: every status is a draft, finished, or counts as open, and every place reads the same lists. */
class TaskStatusVocabularyTest extends TestCase
{
    public function test_finished_is_completed_and_cancelled(): void
    {
        $this->assertSame([TaskStatus::Completed, TaskStatus::Cancelled], TaskStatus::finished());

        foreach (TaskStatus::cases() as $status) {
            $this->assertSame(in_array($status, TaskStatus::finished(), true), $status->isFinished(), $status->value);
        }
    }

    public function test_counts_as_open_is_committed_unfinished_work(): void
    {
        $this->assertSame(
            [TaskStatus::ToDo, TaskStatus::InProgress, TaskStatus::ReadyForReview, TaskStatus::Blocked],
            TaskStatus::countsAsOpen(),
        );

        foreach (TaskStatus::cases() as $status) {
            $this->assertSame(in_array($status, TaskStatus::countsAsOpen(), true), $status->isOpen(), $status->value);
        }
    }

    public function test_a_draft_is_not_open_and_not_finished(): void
    {
        $this->assertNotContains(TaskStatus::Draft, TaskStatus::countsAsOpen());
        $this->assertNotContains(TaskStatus::Draft, TaskStatus::finished());
        $this->assertFalse(TaskStatus::Draft->isOpen());
        $this->assertFalse(TaskStatus::Draft->isFinished());
    }

    public function test_every_status_is_in_exactly_one_group(): void
    {
        foreach (TaskStatus::cases() as $status) {
            $groups = (int) ($status === TaskStatus::Draft) + (int) $status->isFinished() + (int) $status->isOpen();
            $this->assertSame(1, $groups, $status->value);
        }
    }

    public function test_blocked_and_stalled(): void
    {
        foreach (TaskStatus::cases() as $status) {
            $this->assertSame($status === TaskStatus::Blocked, $status->isBlocked(), $status->value);
            $this->assertFalse($status->isStalled(null), $status->value.' without a sprint is never stalled');
            $this->assertSame($status === TaskStatus::Blocked, $status->isStalled(5), $status->value.' in a sprint');
        }
    }

    public function test_values_of_gives_the_raw_values(): void
    {
        $this->assertSame(['completed', 'cancelled'], TaskStatus::valuesOf(TaskStatus::finished()));
    }

    public function test_a_task_knows_when_it_is_stalled_and_when_it_is_overdue_without_a_database(): void
    {
        $yesterday = now()->subDay()->toDateString();

        $this->assertTrue((new Task(['status' => TaskStatus::Blocked, 'sprint_id' => 3]))->isStalled());
        $this->assertFalse((new Task(['status' => TaskStatus::Blocked, 'sprint_id' => null]))->isStalled());

        $this->assertTrue((new Task(['status' => TaskStatus::ToDo, 'due_date' => $yesterday]))->isOverdue());
        $this->assertFalse((new Task(['status' => TaskStatus::Draft, 'due_date' => $yesterday]))->isOverdue(), 'a draft is never overdue');
        $this->assertFalse((new Task(['status' => TaskStatus::Completed, 'due_date' => $yesterday]))->isOverdue());
        $this->assertFalse((new Task(['status' => TaskStatus::ToDo, 'due_date' => now()->toDateString()]))->isOverdue(), 'due today is not late yet');
        $this->assertFalse((new Task(['status' => TaskStatus::ToDo, 'due_date' => null]))->isOverdue());
    }
}
