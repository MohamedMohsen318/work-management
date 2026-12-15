<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The current counters and the historical ones must use one rule. scopeOpenAt is that rule: work that is finished
 * (Completed or Cancelled) is not open, whatever the current counters say through scopeUnfinished(). Draft is left
 * in, because the callers that want it out add that filter themselves.
 */
class TaskOpenAtScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_at_excludes_finished_work_and_work_that_did_not_exist_yet(): void
    {
        $moment = now()->subDays(7);

        Task::factory()->status(TaskStatus::ToDo)->create(['created_at' => now()->subDays(10)]);
        Task::factory()->status(TaskStatus::Draft)->create(['created_at' => now()->subDays(10)]);
        Task::factory()->status(TaskStatus::Completed)->create(['created_at' => now()->subDays(10)]);
        Task::factory()->status(TaskStatus::Cancelled)->create(['created_at' => now()->subDays(10)]);
        Task::factory()->status(TaskStatus::ToDo)->create(['created_at' => now()->subDays(2)]);

        // Only the old To Do and the old Draft were open at $moment.
        $this->assertSame(2, Task::query()->openAt($moment)->count());
    }

    public function test_a_task_cancelled_after_the_moment_is_excluded_too(): void
    {
        $moment = now()->subDays(7);

        Task::factory()->status(TaskStatus::Cancelled)->create(['created_at' => now()->subDays(10)]);

        // Documented trade-off: without a cancellation timestamp the rule cannot tell "cancelled before" from
        // "cancelled after", so both are excluded and the two counters agree.
        $this->assertSame(0, Task::query()->openAt($moment)->count());
    }
}