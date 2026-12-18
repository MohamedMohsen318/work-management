<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operations\Work;

use App\Http\Controllers\Controller;
use App\Enums\UserRole;
use App\Http\Requests\BacklogFilterRequest;
use App\Http\Requests\MoveBacklogRequest;
use App\Models\Task;
use App\Services\Operations\Work\BacklogService;
use App\Services\LookupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class BacklogController extends Controller
{
    public function __construct(private readonly BacklogService $backlog) {}

    public function index(BacklogFilterRequest $request, LookupService $lookups): View
    {
        $this->authorize('viewAny', Task::class);
        $user = $request->user();
        $filters = $request->filters();

        $tasks = Task::query()->visibleTo($user)->backlog()->unfinished()
            ->filter(array_diff_key($filters, ['assignee' => 1, 'due' => 1]) + ($filters['due'] ?? null ? ['due' => $filters['due']] : []))
            ->when(($filters['assignee'] ?? null) === 'none', fn ($q) => $q->whereDoesntHave('assignees'))
            ->when(is_numeric($filters['assignee'] ?? null), fn ($q) => $q->whereHas('assignees', fn ($a) => $a->where('users.id', (int) $filters['assignee'])))
            ->with(['assignees', 'checklistItems', 'team'])
            ->orderByRaw("case priority when 'critical' then 0 when 'high' then 1 when 'medium' then 2 else 3 end")
            ->oldest('created_at')
            ->paginate(10)->withQueryString();

        return view('backlog', [
            'tasks' => $tasks,
            'stats' => $this->backlog->stats($user),
            'filters' => $filters,
            'users' => $lookups->users(),
            'sprints' => in_array($user->role, [UserRole::Owner, UserRole::TechnicalTeamManager], true) ? $lookups->openSprints($user) : collect(),
        ]);
    }

    public function move(MoveBacklogRequest $request): RedirectResponse
    {
        // Only the id goes to the service: it locks the sprint row itself, before the tasks (SprintService::lockAcceptingSprint()).
        $count = $this->backlog->moveToSprint($request->validated('task_ids'), (int) $request->validated('sprint_id'), $request->user());

        return back()->with('success', trans_choice('ui.flash.moved_to_sprint', $count, ['count' => $count]));
    }
}
