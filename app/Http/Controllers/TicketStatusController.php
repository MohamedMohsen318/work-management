<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Http\Requests\UpdateTicketStatusRequest;
use App\Models\Ticket;
use App\Services\TicketService;
use Illuminate\Http\RedirectResponse;

class TicketStatusController extends Controller
{
    public function __construct(
        private readonly TicketService $ticketService
    ) {}

    public function update(UpdateTicketStatusRequest $request, Ticket $ticket): RedirectResponse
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
