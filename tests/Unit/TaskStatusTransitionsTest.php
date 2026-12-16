<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TaskStatus;
use PHPUnit\Framework\TestCase;

/** The task status machine (same pattern as TicketStatus::canTransitionTo()). */
class TaskStatusTransitionsTest extends TestCase
{
    public function test_a_draft_can_only_be_published_or_cancelled(): void
    {
        $this->assertSame([TaskStatus::ToDo, TaskStatus::Cancelled], TaskStatus::Draft->allowedTransitions());
        $this->assertFalse(TaskStatus::Draft->canTransitionTo(TaskStatus::Completed));
        $this->assertFalse(TaskStatus::Draft->canTransitionTo(TaskStatus::InProgress));
        $this->assertFalse(TaskStatus::Draft->canTransitionTo(TaskStatus::Blocked));
    }

    public function test_nothing_ever_moves_back_into_draft(): void
    {
        foreach (TaskStatus::cases() as $status) {
            $this->assertFalse($status->canTransitionTo(TaskStatus::Draft), $status->value.' must not move to draft');
        }
    }

    public function test_completed_and_cancelled_are_reachable_from_every_open_status_except_draft(): void
    {
        foreach ([TaskStatus::ToDo, TaskStatus::InProgress, TaskStatus::ReadyForReview, TaskStatus::Blocked] as $status) {
            $this->assertTrue($status->canTransitionTo(TaskStatus::Completed), $status->value.' -> completed');
            $this->assertTrue($status->canTransitionTo(TaskStatus::Cancelled), $status->value.' -> cancelled');
        }
    }

    public function test_open_statuses_can_move_between_each_other(): void
    {
        $open = [TaskStatus::ToDo, TaskStatus::InProgress, TaskStatus::ReadyForReview, TaskStatus::Blocked];

        foreach ($open as $from) {
            foreach ($open as $to) {
                if ($from !== $to) {
                    $this->assertTrue($from->canTransitionTo($to), "{$from->value} -> {$to->value}");
                }
            }
        }
    }

    public function test_finished_tasks_can_be_reopened_but_not_straight_into_blocked_or_a_finished_status(): void
    {
        $this->assertTrue(TaskStatus::Completed->canTransitionTo(TaskStatus::InProgress));
        $this->assertTrue(TaskStatus::Completed->canTransitionTo(TaskStatus::ToDo));
        $this->assertTrue(TaskStatus::Cancelled->canTransitionTo(TaskStatus::ToDo));
        $this->assertFalse(TaskStatus::Completed->canTransitionTo(TaskStatus::Cancelled));
        $this->assertFalse(TaskStatus::Cancelled->canTransitionTo(TaskStatus::Completed));
        $this->assertFalse(TaskStatus::Completed->canTransitionTo(TaskStatus::Blocked));
    }

    public function test_a_status_never_lists_itself(): void
    {
        foreach (TaskStatus::cases() as $status) {
            $this->assertNotContains($status, $status->allowedTransitions());
        }
    }

    public function test_a_draft_is_neither_open_nor_finished(): void
    {
        $this->assertFalse(TaskStatus::Draft->isOpen());
        $this->assertFalse(TaskStatus::Draft->isFinished());
    }
}
