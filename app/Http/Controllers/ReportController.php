<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Priority;
use App\Enums\TicketCategory;
use App\Http\Requests\ReportFilterRequest;
use App\Models\IssueCluster;
use App\Models\Sprint;
use App\Models\User;
use App\Services\LookupService;
use App\Services\Reports\Exports\ExportRunner;
use App\Services\Reports\Exports\TicketCsvExporter;
use App\Services\Reports\ReportFilters;
use App\Services\Reports\TicketExporter;
use App\Services\ReportService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports, private readonly LookupService $lookups) {}

    public function tickets(ReportFilterRequest $request): View
    {
        $this->authorizeReports();
        $f = $request->toFilters();

        return view('reports.tickets', ['report' => $this->reports->tickets($f, $request->user())] + $this->common($request, $f));
    }

    public function companies(ReportFilterRequest $request): View
    {
        $f = $this->scopedFilters($request);

        return view('reports.companies', ['report' => $this->reports->companies($f, $request->user())] + $this->common($request, $f));
    }

    public function recurrences(ReportFilterRequest $request): View
    {
        $f = $this->scopedFilters($request);

        return view('reports.recurrences', ['report' => $this->reports->recurrences($f, $request->user())] + $this->common($request, $f));
    }

    public function systems(ReportFilterRequest $request): View
    {
        $f = $this->scopedFilters($request);

        return view('reports.systems', ['report' => $this->reports->systems($f, $request->user())] + $this->common($request, $f));
    }

    public function handoffs(ReportFilterRequest $request): View
    {
        $f = $this->scopedFilters($request);

        return view('reports.handoffs', ['report' => $this->reports->handoffs($f, $request->user())] + $this->common($request, $f));
    }

    public function tasks(ReportFilterRequest $request): View
    {
        $f = $this->scopedFilters($request);

        return view('reports.tasks', ['report' => $this->reports->tasks($f, $request->user())] + $this->common($request, $f));
    }

    public function sprints(ReportFilterRequest $request): View
    {
        $f = $this->scopedFilters($request);
        $viewer = $request->user();

        if ($f->assigneeId !== null) {
            Gate::authorize('viewAchievement', User::withTrashed()->findOrFail($f->assigneeId));
        }

        foreach (array_filter([$f->sprintId, $f->compareSprintId]) as $id) {
            abort_unless(Sprint::withTrashed()->find($id)?->canBeSeenBy($viewer) ?? false, 404);
        }

        $data = ['report' => $this->reports->sprints($f, $viewer)];

        if (! $viewer->isAdmin()) {
            $data['users'] = collect([$viewer]);
        }

        return view('reports.sprints', $data + $this->common($request, $f));
    }

    public function exportTickets(ReportFilterRequest $request, ExportRunner $exports, TicketExporter $exporter, TicketCsvExporter $csv): StreamedResponse
    {
        $exports->authorize();

        $query = $exporter->query($request->toFilters(), $request->user());

        return response()->streamDownload(fn () => $csv->stream($query), 'ticket-performance-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function authorizeReports(): void
    {
        Gate::authorize('view-reports');
        Gate::authorize('viewReports', User::class);
    }

    private function scopedFilters(ReportFilterRequest $request): ReportFilters
    {
        $this->authorizeReports();

        $f = $request->toFilters();
        $viewer = $request->user();

        if ($viewer->canManageProjects()) {
            return $f;
        }

        $team = (int) $viewer->team_id;
        abort_if($f->teamId !== null && $f->teamId !== $team, 404);

        foreach (array_filter([$f->sprintId, $f->compareSprintId]) as $sprintId) {
            abort_unless(Sprint::query()->whereKey($sprintId)->where('team_id', $team)->exists(), 404);
        }

        return $f->forTeam($team);
    }

    /** @return array<string, mixed> */
    private function common(ReportFilterRequest $request, ReportFilters $f): array
    {
        $viewer = $request->user();
        $team = $viewer->canManageProjects() ? null : (int) $viewer->team_id;

        return [
            'filters' => $request->filters(),
            'f' => $f,
            'teams' => $this->lookups->teams()->when($team !== null, fn ($teams) => $teams->where('id', $team)->values()),
            'categories' => TicketCategory::cases(),
            'users' => $this->lookups->users()->when($team !== null, fn ($users) => $users->filter(fn (User $u): bool => (int) $u->team_id === $team || $u->is($viewer))->values()),

            'sprintOptions' => Sprint::visibleTo($viewer)->with('team')->orderByDesc('start_date')->limit(30)->get(),
            'priorities' => Priority::cases(),

            'clusters' => IssueCluster::query()->orderBy('title')->limit(200)->get(['id', 'title', 'scope']),
        ];
    }
}
