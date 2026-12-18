<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tech\Tickets;

use App\Enums\Priority;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReminderRequest;
use App\Http\Requests\StoreTicketRequest;
use App\Http\Requests\TicketFilterRequest;
use App\Http\Requests\UpdateTicketRequest;
use App\Models\Ticket;
use App\Policies\TicketPolicy;
use App\Services\ReminderService;
use App\Services\StatsService;
use App\Services\Tech\Tickets\TicketClosureGuard;
use App\Services\Tech\Tickets\TicketListService;
use App\Services\Tech\Tickets\TicketLookupService;
use App\Services\Tech\Tickets\TicketPermissions;
use App\Services\Tech\Tickets\TicketService;
use App\Services\Tech\Tickets\TicketStatusCardsService;
use App\Services\Tech\Tickets\TicketTimeService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function __construct(
        private readonly TicketService $tickets,
        private readonly TicketListService $list,
    ) {}

    public function index(TicketFilterRequest $request, StatsService $stats, TicketLookupService $scoped): View
    {
        $this->authorize('viewAny', Ticket::class);

        $filters = $request->filters();

        // T-01: the scope is part of the query (filter applies it), and the counters, tabs and company list take the same viewer.
        $items = Ticket::query()
            ->filter($filters, $request->user())
            ->with(['team', 'assignees', 'company'])
            ->withCount('followers')
            ->latest('updated_at')->latest('id')
            ->paginate(10)->withQueryString();

        return view('tickets.index', [
            'tickets' => $items,
            'stats' => $stats->tickets($request->user()),
            'typeCounts' => $this->list->typeCounts($filters, $request->user()),
            'companies' => $request->user()->role->canWork() ? $this->list->companies($request->user()) : collect(),
            'statusCards' => app(TicketStatusCardsService::class)->forUser($request->user()),
            'filters' => $filters,
            'teams' => $scoped->filterTeams($request->user()), // only the teams and people inside the viewer's scope
            'users' => $scoped->filterUsers($request->user()),
            'priorities' => Priority::cases(),
            'statuses' => TicketStatus::cases(),
        ]);
    }

    public function create(TicketLookupService $scoped): View
    {
        $this->authorize('create', Ticket::class);

        $viewer = auth()->user();

        return view('tickets.create', [
            'teams' => $scoped->teams($viewer),
            'categories' => TicketCategory::cases(),
            'users' => $scoped->assignees($viewer),
            'followerUsers' => $scoped->followers($viewer),
            'priorities' => Priority::cases(),
            'companies' => $scoped->companies(),
        ]);
    }

    public function store(StoreTicketRequest $request): RedirectResponse
    {
        $ticket = $this->tickets->create($request->validated(), $request->user(), $request->file('attachments', []));

        return redirect()->route('tickets.show', $ticket)->with('success', $ticket->status->isDraft()
            ? __('ticket_drafts.flash.draft_saved', ['reference' => $ticket->reference])
            : __('ui.flash.ticket_created', ['reference' => $ticket->reference]));
    }

    public function show(
        Request $request,
        Ticket $ticket,
        TicketPolicy $policy,
        TicketLookupService $lookup,
        TicketTimeService $time,
        TicketClosureGuard $closure,
    ): View {
        $this->authorize('view', $ticket);

        // Both threads, the deleted lines included, with their author and files: the page reads them, it does not query.
        $ticket->load([
            'internalComments' => fn ($query) => $query->withTrashed()->with(['author', 'deletedBy', 'attachments']),
            'customerComments' => fn ($query) => $query->with(['author', 'attachments']),
        ]);

        return view('tickets.show', TicketPermissions::present($ticket, $request->user(), $policy, $lookup, $time, $closure));
    }

    public function update(UpdateTicketRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->tickets->update($ticket, $request->validated(), $request->user());

        return back()->with('success', __('ui.flash.saved'));
    }

    public function destroy(Ticket $ticket): RedirectResponse
    {
        $this->authorize('delete', $ticket);
        $this->tickets->delete($ticket);

        return redirect()->route('tickets.index')->with('success', __('ui.flash.deleted'));
    }

    public function follow(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('follow', $ticket);
        $this->tickets->follow($ticket, $request->user());

        return back()->with('success', __('ui.flash.following'));
    }

    public function unfollow(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('follow', $ticket);
        $this->tickets->unfollow($ticket, $request->user());

        return back()->with('success', __('ui.flash.unfollowed'));
    }

    public function remind(StoreReminderRequest $request, Ticket $ticket, ReminderService $reminders): RedirectResponse
    {
        $reminders->create($ticket, $request->validated('user_ids'), Carbon::parse($request->validated('remind_at')), $request->validated('message'), $request->user());

        return back()->with('success', __('ui.flash.reminder_created'));
    }
}
