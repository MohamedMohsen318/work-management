<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operations\Work;

use App\Http\Controllers\Controller;
use App\Http\Requests\MoveStalledTaskRequest;
use App\Models\Task;
use App\Services\LookupService;
use App\Services\Operations\Work\TaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "Stalled" = a blocked task that sits inside a sprint (TaskStatus::isStalled()). */
class StalledTaskController extends Controller
{
    public function __construct(
        protected readonly TaskService $tasks,
        protected readonly LookupService $lookups,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Task::class);

        $user = $request->user();

        return view('tasks.stalled', [
            'tasks' => $this->tasks->stalled($user),
            'sprints' => $this->lookups->openSprints($user),
        ]);
    }

    public function move(MoveStalledTaskRequest $request, Task $task): RedirectResponse
    {
        $destination = $request->destination();

        $moved = $this->tasks->moveStalled($task, $destination, $request->user());

        return back()->with('success', $destination === null
            ? __('task_area.flash.moved_to_backlog', ['reference' => $moved->reference])
            : __('task_area.flash.moved_to_sprint', ['reference' => $moved->reference, 'sprint' => $destination->name]));
    }
}
