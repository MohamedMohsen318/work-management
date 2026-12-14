<?php

namespace App\Http\Controllers;

use App\Enums\Priority;
use App\Http\Requests\StoreReminderRequest;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\TaskFilterRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Models\Task;
use App\Services\LookupService;
use App\Services\ReminderService;
use App\Services\TaskLookupService;
use App\Services\TaskService;
use App\Services\TaskStatsService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TaskController extends Controller
{
    public function __construct(
        protected readonly TaskService $tasks,
        protected readonly TaskStatsService $stats,
        protected readonly LookupService $lookups,
        protected readonly TaskLookupService $taskLookups,
        protected readonly ReminderService $reminders,
    ) {}

    public function index(TaskFilterRequest $request): View
    {
        $this->authorize('viewAny', Task::class);

        return view('tasks.index', [
            'tasks' => $this->tasks->paginate($request->user(), $request->filters()),
            'stats' => $this->stats->for($request->user()),
            'filters' => $request->filters(),
            'users' => $this->taskLookups->users($request->user()),
            'sprints' => $this->lookups->openSprints($request->user()),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Task::class);

        return view('tasks.create', [
            'teams' => $this->taskLookups->teams($request->user()),
            'users' => $this->taskLookups->users($request->user()),
            'canPlan' => $request->user()->canManageProjects(),
            'sprints' => $this->lookups->openSprints($request->user()),
            'priorities' => Priority::cases(),
            'defaultTeam' => $request->user()->team_id,
        ]);
    }

    public function store(StoreTaskRequest $request): RedirectResponse
    {
        $task = $this->tasks->create($request->validated(), $request->user(), $request->file('attachments', []));

        return redirect()->route('tasks.show', $task)->with('success', __('ui.flash.task_created', ['reference' => $task->reference]));
    }

    public function show(Request $request, Task $task): View
    {
        $this->authorize('view', $task);

        $task->load(['team', 'sprint', 'assignees', 'checklistItems', 'attachments.uploader', 'links', 'comments.author', 'activities.causer', 'creator']);

        return view('tasks.show', [
            'task' => $task,
            'users' => $this->taskLookups->users($request->user(), $task, $task->team_id),
            'teams' => $this->taskLookups->teams($request->user(), $task),
            'sprints' => $this->lookups->openSprints($request->user())->where('team_id', $task->team_id),
            'priorities' => Priority::cases(),
            'statuses' => [$task->status, ...$task->status->allowedTransitions()],
            'canEdit' => $request->user()->can('update', $task),
            'canPlan' => $request->user()->canManageProjects(),
        ]);
    }

    public function update(UpdateTaskRequest $request, Task $task): RedirectResponse
    {
        $this->tasks->update($task, $request->validated(), $request->user());

        return back()->with('success', __('ui.flash.saved'));
    }

    public function complete(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('complete', $task);
        $this->tasks->complete($task, $request->user());

        return back()->with('success', __('ui.flash.task_completed'));
    }

    public function destroy(Task $task): RedirectResponse
    {
        $this->authorize('delete', $task);
        $this->tasks->delete($task);

        return redirect()->route('tasks.index')->with('success', __('ui.flash.deleted'));
    }

    public function remind(StoreReminderRequest $request, Task $task): RedirectResponse
    {
        $this->reminders->create($task, $request->validated('user_ids'), Carbon::parse($request->validated('remind_at')), $request->validated('message'), $request->user());

        return back()->with('success', __('ui.flash.reminder_created'));
    }
}
