<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\Team;
use App\Models\User;
use App\Services\Operations\Work\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The assignees at the moment a task is completed are written to activity_logs, so reports do not credit today's assignees. */
class TaskCompletionSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $admin;

    private User $first;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
        $this->admin = $this->signIn('admin', $this->team);
        $this->first = $this->makeUser(null, $this->team, ['name' => 'First Person']);
        $this->second = $this->makeUser(null, $this->team, ['name' => 'Second Person']);
    }

    private function completionLog(Task $task): TaskActivity
    {
        return TaskActivity::query()->where('task_id', $task->id)->where('action', 'completed')->firstOrFail();
    }

    private function inProgressTask(): Task
    {
        $task = Task::factory()->create(['team_id' => $this->team->id, 'status' => TaskStatus::InProgress]);
        $task->assignees()->attach([$this->first->id, $this->second->id]);

        return $task;
    }

    public function test_completing_a_task_stores_who_was_assigned_at_that_moment(): void
    {
        $task = $this->inProgressTask();

        $this->post(route('tasks.complete', $task))->assertSessionHasNoErrors();

        $stored = collect($this->completionLog($task)->meta['assignees'])->sortBy('id')->values()->all();
        $this->assertSame([
            ['id' => $this->first->id, 'name' => 'First Person'],
            ['id' => $this->second->id, 'name' => 'Second Person'],
        ], $stored);
    }

    public function test_changing_the_assignees_afterwards_does_not_change_the_stored_ones(): void
    {
        $task = $this->inProgressTask();
        app(TaskService::class)->complete($task, $this->admin);

        $newcomer = $this->makeUser(null, $this->team, ['name' => 'Newcomer']);
        $task->assignees()->sync([$newcomer->id]);

        $ids = collect($this->completionLog($task)->meta['assignees'])->pluck('id')->sort()->values()->all();
        $this->assertSame([$this->first->id, $this->second->id], $ids);
    }

    public function test_completing_through_the_status_change_path_also_stores_them(): void
    {
        $task = $this->inProgressTask();

        app(TaskService::class)->changeStatus($task, TaskStatus::Completed, $this->admin);

        $this->assertCount(2, $this->completionLog($task)->meta['assignees']);
    }

    public function test_a_task_without_assignees_stores_an_empty_list(): void
    {
        $task = Task::factory()->create(['team_id' => $this->team->id, 'status' => TaskStatus::InProgress]);

        app(TaskService::class)->complete($task, $this->admin);

        $this->assertSame([], $this->completionLog($task)->meta['assignees']);
    }

    public function test_other_status_changes_do_not_carry_the_list(): void
    {
        $task = $this->inProgressTask();

        app(TaskService::class)->changeStatus($task, TaskStatus::ReadyForReview, $this->admin);

        $log = TaskActivity::query()->where('task_id', $task->id)->where('action', 'status_changed')->firstOrFail();
        $this->assertArrayNotHasKey('assignees', $log->meta);
    }

    public function test_reopening_and_completing_again_stores_a_new_snapshot(): void
    {
        $task = $this->inProgressTask();
        $service = app(TaskService::class);

        $service->complete($task, $this->admin);
        $service->changeStatus($task, TaskStatus::InProgress, $this->admin);
        $task->assignees()->sync([$this->second->id]);
        $service->complete($task->fresh(), $this->admin);

        $logs = TaskActivity::query()->where('task_id', $task->id)->where('action', 'completed')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertCount(2, $logs[0]->meta['assignees']);
        $this->assertCount(1, $logs[1]->meta['assignees']);
    }
}
