<?php

namespace App\Http\Controllers;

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
    public function __construct(
        protected readonly TaskService $tasks,
        protected readonly LookupService $lookups,
    ) {}

    public function index(): View
    {
        $this->authorize('viewAny', Task::class);

        return view('tasks.stalled', [
            'tasks' => $this->tasks->stalled(auth()->user()),
            'sprints' => $this->lookups->openSprints(auth()->user()),
        ]);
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
