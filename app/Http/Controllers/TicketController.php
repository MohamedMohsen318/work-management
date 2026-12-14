<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Http\Requests\StoreReminderRequest;
use App\Http\Requests\StoreTicketRequest;
use App\Http\Requests\TicketFilterRequest;
use App\Http\Requests\UpdateTicketRequest;
use App\Models\Ticket;
use App\Services\LookupService;
use App\Services\ReminderService;
use App\Services\StatsService;
use App\Services\TicketLookupService;
use App\Services\TicketListService;
use App\Services\TicketService;
use App\Services\TicketStatusCardsService;
use App\Services\TicketTimeService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function index(TicketFilterRequest $request, StatsService $stats, LookupService $lookups, TicketLookupService $scoped): View
    {
        $this->authorize('viewAny', Ticket::class);

        // Drafts are private, so the list needs to know who is asking (viewer_id is never read from the URL).
        $filters = $request->filters() + ['viewer_id' => $request->user()->id];

        // T-01: the scope is part of the query, and the counters, tabs and suggestions take the same viewer.
        $items = Ticket::query()
            ->visibleTo($request->user())
            ->filter($filters)
            ->with(['team', 'category', 'assignees'])
            ->withCount('followers')
            ->latest('updated_at')->latest('id')
            ->paginate(10)->withQueryString();

        return view('tickets.index', [
            'tickets' => $items,
            'stats' => $stats->tickets($request->user()),
            'typeCounts' => app(TicketListService::class)->typeCounts($filters, $request->user()),
            'customers' => app(TicketListService::class)->customers($request->user()),
            'statusCards' => app(TicketStatusCardsService::class)->forUser($request->user()),
            'filters' => $request->filters(),
            'teams' => $scoped->filterTeams($request->user()), // only the teams and people inside the viewer's scope
            'categories' => $lookups->categories(),
            'users' => $scoped->filterUsers($request->user()),
            'priorities' => Priority::cases(),
            'statuses' => TicketStatus::cases(),
        ]);
    }

    public function create(LookupService $lookups, TicketLookupService $scoped): View
    {
        $this->authorize('create', Ticket::class);

        $viewer = auth()->user();

        return view('tickets.create', [
            'teams' => $scoped->teams($viewer),
            'categories' => $lookups->categories(),
            'users' => $scoped->assignees($viewer),
            'followerUsers' => $scoped->followers($viewer),
            'priorities' => Priority::cases(),
        ]);
    }

    public function store(StoreTicketRequest $request): RedirectResponse
    {
        $ticket = $this->tickets->create($request->validated(), $request->user(), $request->file('attachments', []));

        return redirect()->route('tickets.show', $ticket)->with('success', $ticket->status->isDraft()
            ? __('ticket_drafts.flash.draft_saved', ['reference' => $ticket->reference])
            : __('ui.flash.ticket_created', ['reference' => $ticket->reference]));
    }

    public function show(Ticket $ticket, TicketTimeService $times, LookupService $lookups, TicketLookupService $scoped): View
    {
        $this->authorize('view', $ticket);

        // The staff side of the page is a policy question like any other. A client who follows the ticket gets the
        // allowed fields only, and the staff-only data is not even loaded for them (T-02).
        $internal = auth()->user()->can('viewInternal', $ticket);

        $ticket->load($internal
            ? ['team', 'category', 'creator', 'assignees', 'followers', 'attachments.uploader', 'links', 'comments.author', 'activities.causer', 'statusHistories']
            : ['category']);

        return view('tickets.show', [
            'ticket' => $ticket,
            'internal' => $internal,
            'times' => $internal ? $times->formatted($ticket) : [],
            'transitions' => collect($ticket->status->allowedTransitions())->reject(fn (TicketStatus $s): bool => $s === TicketStatus::Resolved),
            'users' => $internal ? $scoped->followers(auth()->user(), $ticket) : collect(), // followers and reminders
            'assigneeUsers' => $internal ? $scoped->assignees(auth()->user(), $ticket) : collect(),
            'teams' => $internal ? $scoped->teams(auth()->user(), $ticket) : collect(),
            'categories' => $lookups->categories(),
            'priorities' => Priority::cases(),
            'isFollowing' => $internal && $ticket->followers->contains(auth()->user()),
        ]);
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
