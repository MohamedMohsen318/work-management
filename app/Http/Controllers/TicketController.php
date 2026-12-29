<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Requests\StoreTicketRequest;
use App\Http\Requests\UpdateTicketRequest;
use App\Http\Requests\UpdateTicketStatusRequest;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketService;
use App\Services\TicketStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function __construct(
        private readonly TicketService $ticketService
    ) {}

    public function index(): View
    {
        return view('tickets.index', [
            'tickets' => Ticket::query()->with('assignee')->latest('number')->simplePaginate(15),
        ]);
    }

    public function create(): View
    {
        return view('tickets.create', [
            'categories' => Category::query()->orderBy('name')->get(),
            'users' => User::query()->orderBy('name')->get(),
            'priorities' => TicketPriority::cases(),
        ]);
    }

    public function store(StoreTicketRequest $request): RedirectResponse
    {
        $ticket = $this->ticketService->create(
            $request->user(),
            $request->validated()
        );

        return to_route('tickets.show', $ticket);
    }

    public function show(Ticket $ticket): View
    {
        $ticket->load(['category', 'assignee', 'creator']);

        return view('tickets.show', ['ticket' => $ticket]);
    }

    public function edit(Ticket $ticket): View
    {
        return view('tickets.edit', [
            'ticket' => $ticket,
            'categories' => Category::query()->orderBy('name')->get(),
            'users' => User::query()->orderBy('name')->get(),
            'priorities' => TicketPriority::cases(),
        ]);
    }

    public function update(UpdateTicketRequest $request, Ticket $ticket): RedirectResponse
    {
        $ticket->update($request->validated());

        return to_route('tickets.show', $ticket)->with('status', __('app.saved'));
    }

    public function updateStatus(UpdateTicketStatusRequest $request, Ticket $ticket, TicketStatusService $statusService): RedirectResponse
    {
        $statusService->move(
            $ticket,
            $request->enum('status', TicketStatus::class),
            $request->enum('expected_status', TicketStatus::class),
            $request->validated('reason')
        );

        return to_route('tickets.show', $ticket)->with('status', __('app.saved'));
    }
}
