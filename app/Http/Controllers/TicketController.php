<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Http\Requests\TicketRequest;
use App\Http\Requests\UpdateTicketStatusRequest;
use App\Models\Ticket;
use App\Services\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function __construct(
        private readonly TicketService $ticketService
    ) {}

    public function index(): View
    {
        return view('tickets.index', ['tickets' => $this->ticketService->list()]);
    }

    public function create(): View
    {
        return view('tickets.create', $this->ticketService->formOptions());
    }

    public function store(TicketRequest $request): RedirectResponse
    {
        $ticket = $this->ticketService->create($request->user(), $request->validated());

        return to_route('tickets.show', $ticket);
    }

    public function show(Ticket $ticket): View
    {
        return view('tickets.show', ['ticket' => $this->ticketService->details($ticket)]);
    }

    public function edit(Ticket $ticket): View
    {
        return view('tickets.edit', ['ticket' => $ticket, ...$this->ticketService->formOptions()]);
    }

    public function update(TicketRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->ticketService->update($ticket, $request->validated());

        return to_route('tickets.show', $ticket)->with('status', __('app.saved'));
    }

    public function updateStatus(UpdateTicketStatusRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->ticketService->changeStatus(
            $ticket,
            $request->enum('status', TicketStatus::class),
            $request->enum('expected_status', TicketStatus::class),
            $request->validated('reason')
        );

        return to_route('tickets.show', $ticket)->with('status', __('app.saved'));
    }
}
