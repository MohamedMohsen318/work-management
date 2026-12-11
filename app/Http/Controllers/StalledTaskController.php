<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\TaskStatus;
use App\Http\Requests\MoveStalledTaskRequest;
use App\Models\Sprint;
use App\Models\Task;
use App\Services\LookupService;
use App\Services\TaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** "Stalled" = a blocked task that sits inside a sprint. */
class StalledTaskController extends Controller
{
    public function __construct(private readonly TaskService $tasks) {}

    public function index(LookupService $lookups): View
    {
        $this->authorize('viewAny', Task::class);

        $tasks = Task::query()
            ->visibleTo(auth()->user())
            ->where('status', TaskStatus::Blocked->value)
            ->whereNotNull('sprint_id')
            ->with(['sprint', 'team', 'assignees'])
            ->oldest('blocked_at')
            ->paginate(15);

        return view('tasks.stalled', ['tasks' => $tasks, 'sprints' => $lookups->openSprints()]);
    }

    public function move(MoveStalledTaskRequest $request, Task $task): RedirectResponse
    {
        $sprintId = $request->validated('sprint_id');
        $destination = $sprintId === null ? null : Sprint::query()->findOrFail($sprintId);

        $moved = $this->tasks->moveStalled($task, $destination, $request->user());

        return back()->with('success', $destination === null
            ? __('task_area.flash.moved_to_backlog', ['reference' => $moved->reference])
            : __('task_area.flash.moved_to_sprint', ['reference' => $moved->reference, 'sprint' => $destination->name]));
    }
}
