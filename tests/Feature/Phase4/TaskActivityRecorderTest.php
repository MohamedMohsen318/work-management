<?php

declare(strict_types=1);

namespace Tests\Feature\Phase4;

use App\Enums\TaskActivityAction;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\User;
use App\Services\Activity\ActivityRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The task recorder, including the sprint column a move and a carry-over carry. */
class TaskActivityRecorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_writes_the_status_pair_and_the_sprint(): void
    {
        $actor = User::factory()->create();
        $task = Task::factory()->create();
        $task->activities()->delete();
        $sprint = Sprint::factory()->create();

        app(ActivityRecorder::class)->record($task, TaskActivityAction::MovedToSprint, $actor, [
            'from_sprint' => 'Sprint 1', 'to_sprint' => $sprint->name, 'sprint_id' => $sprint->id,
        ]);

        $row = TaskActivity::query()->where('task_id', $task->id)->firstOrFail();

        $this->assertSame(TaskActivityAction::MovedToSprint, $row->action);
        $this->assertSame($sprint->id, $row->sprint_id);
        $this->assertSame($sprint->name, $row->meta['to_sprint']);
        $this->assertSame($actor->id, $row->actor_id);
    }

    public function test_completion_records_the_status_it_landed_in(): void
    {
        $task = Task::factory()->create();
        $task->activities()->delete();

        app(ActivityRecorder::class)->record($task, TaskActivityAction::Completed, null, ['from' => 'in_progress', 'to' => 'completed']);

        $row = TaskActivity::query()->where('task_id', $task->id)->firstOrFail();

        $this->assertSame('in_progress', $row->from_status?->value);
        $this->assertSame('completed', $row->to_status?->value);
    }
}
