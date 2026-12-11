<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Http\Requests\StoreReminderRequest;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\TaskFilterRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Models\Task;
use App\Services\LookupService;
use App\Services\ReminderService;
use App\Services\StatsService;
use App\Services\TaskService;
use App\Services\TaskStatsService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TaskController extends Controller
{
    public function __construct(private readonly TaskService $tasks) {}

    public function index(TaskFilterRequest $request, StatsService $stats, LookupService $lookups): View
    {
        $this->authorize('viewAny', Task::class);

        $items = Task::query()
            ->visibleTo($request->user())
            ->filter($request->filters())
            ->with(['sprint', 'assignees', 'checklistItems'])
            ->latest('updated_at')->latest('id')
            ->paginate(10)->withQueryString();

        return view('tasks.index', [
            'tasks' => $items,
            'stats' => app(TaskStatsService::class)->for($request->user()),
            'filters' => $request->filters(),
            'users' => $lookups->users(),
            'sprints' => $lookups->openSprints(),
            'priorities' => Priority::cases(),
            'statuses' => TaskStatus::cases(),
        ]);
    }

    public function create(Request $request, LookupService $lookups): View
    {
        $this->authorize('create', Task::class);

        return view('tasks.create', [
            'teams' => $lookups->teams(),
            'users' => $lookups->users(),
            'sprints' => $lookups->openSprints(),
            'priorities' => Priority::cases(),
            'defaultTeam' => $request->user()->team_id,
        ]);
    }

    public function store(StoreTaskRequest $request): RedirectResponse
    {
        $task = $this->tasks->create($request->validated(), $request->user(), $request->file('attachments', []));

        return redirect()->route('tasks.show', $task)->with('success', __('ui.flash.task_created', ['reference' => $task->reference]));
    }

    public function show(Task $task, LookupService $lookups): View
    {
        $this->authorize('view', $task);

        $task->load(['team', 'sprint', 'assignees', 'checklistItems', 'attachments.uploader', 'links', 'comments.author', 'activities.causer', 'creator']);

        return view('tasks.show', [
            'task' => $task,
            'users' => $lookups->users(),
            'teams' => $lookups->teams(),
            'sprints' => $lookups->openSprints()->where('team_id', $task->team_id),
            'priorities' => Priority::cases(),
            'statuses' => [$task->status, ...$task->status->allowedTransitions()],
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

    public function remind(StoreReminderRequest $request, Task $task, ReminderService $reminders): RedirectResponse
    {
        $reminders->create($task, $request->validated('user_ids'), Carbon::parse($request->validated('remind_at')), $request->validated('message'), $request->user());

        return back()->with('success', __('ui.flash.reminder_created'));
    }
}
