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
use App\Services\Reports\TicketExporter;
use App\Services\ReportService;
use App\Services\Reports\ReportFilters;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports, private readonly LookupService $lookups) {}

    public function tickets(ReportFilterRequest $request): View
    {
        $this->authorizeReports();
        $f = $request->toFilters(); // the rows are scoped by ReportService (R-01), never by a query string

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

        // Who may be picked is decided from the signed-in user, never from the query string.
        if ($f->assigneeId !== null) {
            Gate::authorize('viewAchievement', User::withTrashed()->findOrFail($f->assigneeId));
        }

        // A sprint named in the query string is out of scope for this person, or it is not a page that exists.
        foreach (array_filter([$f->sprintId, $f->compareSprintId]) as $id) {
            abort_unless(Sprint::withTrashed()->find($id)?->canBeSeenBy($viewer) ?? false, 404);
        }

        $data = ['report' => $this->reports->sprints($f, $viewer)];

        if (! $viewer->isAdmin()) {
            $data['users'] = collect([$viewer]);
        }

        return view('reports.sprints', $data + $this->common($request, $f));
    }

    /** CSV export of the tickets that match the report filters (UTF-8 with BOM so Excel opens Arabic correctly). */
    public function exportTickets(ReportFilterRequest $request, ExportRunner $exports, TicketExporter $exporter, TicketCsvExporter $csv): StreamedResponse
    {
        $exports->authorize();

        // The same rows as the PDF and Excel exports and the report page (TicketExporter::query()), scoped by the
        // report service and not by the controller (R-01).
        $query = $exporter->query($request->toFilters(), $request->user());

        return response()->streamDownload(fn () => $csv->stream($query), 'ticket-performance-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The filters this person may really use (T-05): clients have no reports, and a member is held to their own
     * team. Naming another team or its sprint answers 404; a member without a team gets an empty report.
     */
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

        $team = (int) $viewer->team_id; // 0 when there is no team: matches nothing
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
            // The picker offers exactly the sprints the report serves: a manager's own team's, never every team's, so
            // choosing a sprint can no longer land on the 404 the report answers for a sprint outside visibleTo.
            'sprintOptions' => Sprint::visibleTo($viewer)->with('team')->orderByDesc('start_date')->limit(30)->get(),
            'priorities' => Priority::cases(),
            // Phase 7: the cluster dimension needs the clusters to name them in the filter.
            'clusters' => IssueCluster::query()->orderBy('title')->limit(200)->get(['id', 'title', 'scope']),
        ];
    }
}
