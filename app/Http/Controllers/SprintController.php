<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CompleteSprintMode;
use App\Enums\SprintStatus;
use App\Enums\UserRole;
use App\Http\Requests\CompleteSprintRequest;
use App\Http\Requests\SprintFilterRequest;
use App\Http\Requests\StoreSprintRequest;
use App\Http\Requests\UpdateSprintRequest;
use App\Models\Sprint;
use App\Services\LookupService;
use App\Services\Operations\Work\SprintService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SprintController extends Controller
{
    public function __construct(
        protected readonly SprintService $sprints,
        protected readonly LookupService $lookups,
    ) {}

    public function index(SprintFilterRequest $request): View
    {
        $this->authorize('viewAny', Sprint::class);
        $user = $request->user();

        return view('sprints.index', [
            'sprints' => $this->sprints->paginate($user, $request->filters()),
            'stats' => $this->sprints->statusCounts($user),
            'filters' => $request->filters(),
            'teams' => $user->role === UserRole::Owner ? $this->lookups->teams() : $this->lookups->teams()->where('id', $user->team_id)->values(),
            'statuses' => SprintStatus::cases(),
            'blocked' => $this->sprints->blockedTasks($user),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Sprint::class);

        return view('sprints.create', ['teams' => $this->lookups->teams()]);
    }

    public function store(StoreSprintRequest $request): RedirectResponse
    {
        $sprint = $this->sprints->create($request->validated(), $request->user());

        return redirect()->route('sprints.show', $sprint)->with('success', __('ui.flash.sprint_created'));
    }

    public function show(Request $request, Sprint $sprint): View
    {
        $this->authorize('view', $sprint);
        $sprint->load(['team', 'creator']);

        return view('sprints.show', [
            'sprint' => $sprint,
            'overview' => $this->sprints->overview($sprint, $request->user()),
            'preview' => $this->sprints->completionPreview($sprint),
            'modes' => CompleteSprintMode::cases(),
            'activities' => $this->sprints->recentActivity($sprint),
        ]);
    }

    public function edit(Sprint $sprint): View
    {
        $this->authorize('update', $sprint);

        return view('sprints.edit', ['sprint' => $sprint->load('team')]);
    }

    public function update(UpdateSprintRequest $request, Sprint $sprint): RedirectResponse
    {
        $this->sprints->update($sprint, $request->validated(), $request->user());

        return redirect()->route('sprints.show', $sprint)->with('success', __('ui.flash.saved'));
    }

    public function activate(Request $request, Sprint $sprint): RedirectResponse
    {
        $this->authorize('update', $sprint);
        $this->sprints->activate($sprint, $request->user());

        return back()->with('success', __('ui.flash.sprint_activated'));
    }

    public function complete(CompleteSprintRequest $request, Sprint $sprint): RedirectResponse
    {
        $summary = $this->sprints->complete(
            $sprint,
            CompleteSprintMode::from($request->validated('mode')),
            $request->validated('destination_sprint_id') ? (int) $request->validated('destination_sprint_id') : null,
            $request->user(),
        );

        return redirect()->route('sprints.show', $sprint)->with('success', __('ui.flash.sprint_completed', $summary));
    }

    public function cancel(Request $request, Sprint $sprint): RedirectResponse
    {
        $this->authorize('complete', $sprint);
        $this->sprints->cancel($sprint, $request->user());

        return redirect()->route('sprints.index')->with('success', __('ui.flash.sprint_cancelled'));
    }
}
