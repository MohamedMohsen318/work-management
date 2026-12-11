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
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports, private readonly LookupService $lookups) {}

    public function tickets(ReportFilterRequest $request): View
    {
        Gate::authorize('view-reports');

        return view('reports.tickets', ['report' => $this->reports->tickets($request->toFilters())] + $this->common($request));
    }

    public function tasks(ReportFilterRequest $request): View
    {
        Gate::authorize('view-reports');

        return view('reports.tasks', ['report' => $this->reports->tasks($request->toFilters())] + $this->common($request));
    }

    public function sprints(ReportFilterRequest $request): View
    {
        Gate::authorize('view-reports');
        $f = $request->toFilters();
        $viewer = $request->user();

        // Who may be picked is decided from the signed-in user, never from the query string.
        if ($f->assigneeId !== null) {
            Gate::authorize('viewAchievement', User::withTrashed()->findOrFail($f->assigneeId));
        }

        $data = ['report' => $this->reports->sprints($f)];

        if (! $viewer->isAdmin()) {
            $data['users'] = collect([$viewer]);
        }

        return view('reports.sprints', $data + $this->common($request));
    }

    /** CSV export of the tickets that match the report filters (UTF-8 with BOM so Excel opens Arabic correctly). */
    public function exportTickets(ReportFilterRequest $request): StreamedResponse
    {
        Gate::authorize('view-reports');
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

    /** @return array<string, mixed> */
    private function common(ReportFilterRequest $request): array
    {
        return [
            'filters' => $request->filters(),
            'f' => $request->toFilters(),
            'teams' => $this->lookups->teams(),
            'categories' => $this->lookups->categories(),
            'users' => $this->lookups->users(),
            'sprintOptions' => Sprint::query()->with('team')->orderByDesc('start_date')->limit(30)->get(),
            'priorities' => Priority::cases(),
        ];
    }
}
