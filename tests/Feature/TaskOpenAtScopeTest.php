<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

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

        $this->assertSame(1, Task::query()->openAt($moment)->count());
    }

    public function test_a_task_cancelled_after_the_moment_is_excluded_too(): void
    {
        $moment = now()->subDays(7);

        Task::factory()->status(TaskStatus::Cancelled)->create(['created_at' => now()->subDays(10)]);

        $this->assertSame(0, Task::query()->openAt($moment)->count());
    }
}
