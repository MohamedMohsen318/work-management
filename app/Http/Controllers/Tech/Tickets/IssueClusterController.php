<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tech\Tickets;

use App\Http\Controllers\Controller;
use App\Enums\ClusterScope;
use App\Enums\ClusterStatus;
use App\Http\Requests\StoreIssueClusterRequest;
use App\Http\Requests\UpdateIssueClusterRequest;
use App\Models\Company;
use App\Models\IssueCluster;
use App\Models\Ticket;
use App\Services\Tech\Tickets\IssueClusterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The cluster screens: list, show, create, edit, attach and detach a ticket, close.
 *
 * The controller is thin on purpose: every rule about who may join a cluster and how the counters move lives in
 * IssueClusterService, and this class only validates input, authorises and redirects.
 */
class IssueClusterController extends Controller
{
    public function __construct(private readonly IssueClusterService $clusters) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', IssueCluster::class);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'scope' => (string) $request->query('scope', ''),
            'status' => (string) $request->query('status', ''),
        ];

        $clusters = IssueCluster::query()
            ->with('company')
            ->withCount('tickets')
            ->when($filters['q'] !== '', fn ($query) => $query->where('title', 'like', '%'.$filters['q'].'%'))
            ->when($filters['scope'] !== '', fn ($query) => $query->where('scope', $filters['scope']))
            ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('clusters.index', [
            'clusters' => $clusters,
            'filters' => $filters,
            'scopes' => ClusterScope::cases(),
            'statuses' => ClusterStatus::cases(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', IssueCluster::class);

        return view('clusters.create', [
            'cluster' => new IssueCluster(['scope' => ClusterScope::Company, 'status' => ClusterStatus::Open]),
            'companies' => Company::query()->orderBy('name')->get(['id', 'name']),
            'scopes' => ClusterScope::cases(),
        ]);
    }

    public function store(StoreIssueClusterRequest $request): RedirectResponse
    {
        $cluster = $this->clusters->create($request->validated(), $request->user());

        return redirect()->route('clusters.show', $cluster)->with('success', __('clusters.flash.created'));
    }

    public function show(IssueCluster $cluster): View
    {
        $this->authorize('view', $cluster);

        $cluster->load(['company', 'creator', 'mergedInto']);

        return view('clusters.show', [
            'cluster' => $cluster,
            'tickets' => $cluster->tickets()->with(['company', 'team'])->paginate(20),
            'statuses' => ClusterStatus::cases(),
        ]);
    }

    public function edit(IssueCluster $cluster): View
    {
        $this->authorize('update', $cluster);

        return view('clusters.edit', ['cluster' => $cluster]);
    }

    public function update(UpdateIssueClusterRequest $request, IssueCluster $cluster): RedirectResponse
    {
        $this->clusters->update($cluster, $request->validated(), $request->user());

        return redirect()->route('clusters.show', $cluster)->with('success', __('clusters.flash.updated'));
    }

    /** Link a ticket to this cluster, by its reference. The pairing rules are the service's. */
    public function attach(Request $request, IssueCluster $cluster): RedirectResponse
    {
        $this->authorize('attach', $cluster);

        $validated = $request->validate(['reference' => ['required', 'string', 'max:40']], [], ['reference' => __('clusters.fields.ticket')]);

        $ticket = Ticket::query()->where('reference', trim($validated['reference']))->first();

        if ($ticket === null || ! $ticket->canBeSeenBy($request->user())) {
            abort(404);
        }

        $this->clusters->attach($ticket, $cluster, $request->user());

        return back()->with('success', __('clusters.flash.attached', ['reference' => $ticket->reference]));
    }

    public function detach(Request $request, IssueCluster $cluster, Ticket $ticket): RedirectResponse
    {
        $this->authorize('attach', $cluster);

        if (! $ticket->canBeSeenBy($request->user())) {
            abort(404);
        }

        if ((int) $ticket->cluster_id !== (int) $cluster->getKey()) {
            abort(404);
        }

        $this->clusters->unlink($ticket, 'manual', $request->user());

        return back()->with('success', __('clusters.flash.detached', ['reference' => $ticket->reference]));
    }

    /** Closing a cluster never touches a ticket: a resolved cluster holding open tickets is a normal state. */
    public function close(Request $request, IssueCluster $cluster): RedirectResponse
    {
        $this->authorize('close', $cluster);

        $validated = $request->validate(['status' => ['required', 'in:open,monitoring,resolved']]);
        $status = ClusterStatus::from($validated['status']);

        $this->clusters->close($cluster, $status, $request->user());

        return back()->with('success', __('clusters.flash.closed', ['status' => $status->label()]));
    }
}
