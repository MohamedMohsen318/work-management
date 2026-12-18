<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operations\Work;

use App\Http\Controllers\Controller;
use App\Enums\Priority;
use App\Http\Requests\StoreReminderRequest;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\TaskFilterRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\User;
use App\Services\LookupService;
use App\Services\ReminderService;
use App\Services\Operations\Work\TaskLookupService;
use App\Services\Operations\Work\TaskService;
use App\Services\Operations\Work\TaskStatsService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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

        $user = $request->user();
        $filters = $request->filters();

        return view('tasks.index', [
            'tasks' => $this->tasks->paginate($user, $filters),
            'stats' => $this->stats->for($user),
            'filters' => $filters,
            'users' => $this->taskLookups->users($user),
            'sprints' => $this->lookups->openSprints($user),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Task::class);

        $user = $request->user();

        return view('tasks.create', [
            'teams' => $this->taskLookups->teams($user),
            'users' => $this->taskLookups->users($user),
            'canPlan' => $user->can('plan', Task::class),
            'sprints' => $this->lookups->openSprints($user),
            'priorities' => Priority::cases(),
            'defaultTeam' => $user->team_id,
        ]);
    }

    public function store(StoreTaskRequest $request): RedirectResponse
    {
        $task = $this->tasks->create($request->validated(), $request->user(), $request->file('attachments', []));

        return redirect()->route('tasks.show', $task)->with('success', __('ui.flash.task_created', ['reference' => $task->reference]));
    }

    public function show(Request $request, Task $task): View
    {
        $user = $request->user();

        // Assignees are read once; the policy checks and the lookups below reuse the loaded relation.
        $task->loadMissing('assignees');
        $this->authorize('view', $task);

        $task->load([
            'team', 'sprint', 'checklistItems', 'attachments.uploader', 'links', 'creator',
            // Deleted comments stay on the page as a "comment deleted" line, with their author and files.
            'comments' => fn ($query) => $query->withTrashed()->with(['author', 'deletedBy', 'attachments']),
        ]);

        return view('tasks.show', [
            'task' => $task,
            'users' => $this->taskLookups->users($user, $task, $task->team_id),
            'teams' => $this->taskLookups->teams($user, $task),
            'sprints' => $this->openSprintsOfTeam($user, (int) $task->team_id),
            'priorities' => Priority::cases(),
            'statuses' => [$task->status, ...$task->status->allowedTransitions()],
            'canEdit' => $user->can('update', $task),
            'canPlan' => $user->can('plan', $task),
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

    /**
     * Sprints of one team that still accept tasks and that $viewer may see, filtered in the query.
     * Same chain as LookupService::openSprints() plus the team (follow-up: give that method a team argument).
     *
     * @return Collection<int, Sprint>
     */
    private function openSprintsOfTeam(User $viewer, int $teamId): Collection
    {
        return Sprint::query()->visibleTo($viewer)->acceptingTasks()->where('team_id', $teamId)->with('team')->orderBy('start_date')->get();
    }
}
