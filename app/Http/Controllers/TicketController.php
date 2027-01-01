<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Http\Requests\StoreTicketRequest;
use App\Http\Requests\UpdateTicketRequest;
use App\Http\Requests\UpdateTicketStatusRequest;
use App\Models\Ticket;
use App\Services\TicketService;
use App\Services\TicketStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function __construct(
        private readonly TicketService $ticketService,
        private readonly TicketStatusService $statusService
    ) {}

    public function index(): View
    {
        return view('tickets.index', ['tickets' => $this->ticketService->list()]);
    }

    public function create(): View
    {
        return view('tickets.create', $this->ticketService->formOptions());
    }

    public function store(StoreTicketRequest $request): RedirectResponse
    {
        $ticket = $this->ticketService->create($request->user(), $request->validated());

        return to_route('tickets.show', $ticket);
    }

    public function show(Ticket $ticket): View
    {
        return view('tickets.show', [
            'ticket' => $this->ticketService->details($ticket),
            'moves' => $this->statusService->movesFor($ticket),
        ]);
    }

    public function edit(Ticket $ticket): View
    {
        return view('tickets.edit', ['ticket' => $ticket, ...$this->ticketService->formOptions()]);
    }

    public function update(UpdateTicketRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->ticketService->update($ticket, $request->validated());

        return to_route('tickets.show', $ticket)->with('status', __('app.saved'));
    }

    public function updateStatus(UpdateTicketStatusRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->statusService->move(
            $ticket,
            $request->enum('status', TicketStatus::class),
            $request->enum('expected_status', TicketStatus::class),
            $request->validated('reason')
        );

        return to_route('tickets.show', $ticket)->with('status', __('app.saved'));
    }
}
