<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Priority;
use App\Http\Requests\ReportFilterRequest;
use App\Models\Sprint;
use App\Models\Ticket;
use App\Models\User;
use App\Services\LookupService;
use App\Services\ReportService;
use App\Services\Reports\CsvRow;
use App\Support\ReportFilters;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports, private readonly LookupService $lookups) {}

    public function tickets(ReportFilterRequest $request): View
    {
        $f = $this->scopedFilters($request);

        return view('reports.tickets', ['report' => $this->reports->tickets($f)] + $this->common($request, $f));
    }

    public function tasks(ReportFilterRequest $request): View
    {
        $f = $this->scopedFilters($request);

        return view('reports.tasks', ['report' => $this->reports->tasks($f)] + $this->common($request, $f));
    }

    public function sprints(ReportFilterRequest $request): View
    {
        $f = $this->scopedFilters($request);
        $viewer = $request->user();

        // Who may be picked is decided from the signed-in user, never from the query string.
        if ($f->assigneeId !== null) {
            Gate::authorize('viewAchievement', User::withTrashed()->findOrFail($f->assigneeId));
        }

        $data = ['report' => $this->reports->sprints($f)];

        if (! $viewer->isAdmin()) {
            $data['users'] = collect([$viewer]);
        }

        return view('reports.sprints', $data + $this->common($request, $f));
    }

    /** CSV export of the tickets that match the report filters (UTF-8 with BOM so Excel opens Arabic correctly). */
    public function exportTickets(ReportFilterRequest $request): StreamedResponse
    {
        Gate::authorize('view-reports');
        Gate::authorize('exportReports', User::class);
        $f = $request->toFilters();

        $query = Ticket::query()->with(['team', 'category', 'assignees'])
            ->when($f->teamId, fn ($q, int $v) => $q->where('team_id', $v))
            ->when($f->categoryId, fn ($q, int $v) => $q->where('category_id', $v))
            ->when($f->priority, fn ($q, string $v) => $q->where('priority', $v))
            ->when($f->assigneeId, fn ($q, int $v) => $q->whereHas('assignees', fn ($a) => $a->where('users.id', $v)))
            ->whereBetween('created_at', [$f->from, $f->to])->orderBy('id');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Ticket ID', 'Title', 'Team', 'Category', 'Priority', 'Status', 'Assignees', 'Created', 'Resolved']);

            $query->chunkById(200, function ($tickets) use ($out): void {
                foreach ($tickets as $t) {
                    CsvRow::write($out, [$t->reference, $t->title, $t->team->name, $t->category->name, $t->priority->value, $t->status->value,
                        $t->assignees->pluck('name')->implode('; '), $t->created_at->format('Y-m-d'), $t->resolved_at?->format('Y-m-d')]);
                }
            });

            fclose($out);
        }, 'ticket-performance-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The filters this person may really use (T-05): clients have no reports, and a member is held to their own
     * team. Naming another team or its sprint answers 404; a member without a team gets an empty report.
     */
    private function scopedFilters(ReportFilterRequest $request): ReportFilters
    {
        Gate::authorize('view-reports');
        Gate::authorize('viewReports', User::class);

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
            'categories' => $this->lookups->categories(),
            'users' => $this->lookups->users()->when($team !== null, fn ($users) => $users->filter(fn (User $u): bool => (int) $u->team_id === $team || $u->is($viewer))->values()),
            'sprintOptions' => Sprint::query()->with('team')->when($team !== null, fn ($q) => $q->where('team_id', $team))->orderByDesc('start_date')->limit(30)->get(),
            'priorities' => Priority::cases(),
        ];
    }
}
