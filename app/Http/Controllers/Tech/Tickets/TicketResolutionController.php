<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tech\Tickets;

use App\Http\Controllers\Controller;
use App\Enums\ResolutionResult;
use App\Http\Requests\ResolveTicketRequest;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketService;
use Illuminate\Http\RedirectResponse;

class TicketResolutionController extends Controller
{
    public function store(ResolveTicketRequest $request, Ticket $ticket, TicketService $tickets): RedirectResponse
    {
        $reason = $request->filled('closure_reason') ? (string) $request->validated('closure_reason') : null;

        $tickets->resolve($ticket, ResolutionResult::from($request->validated('result')), $request->validated('summary'), $request->user(), $reason);

        return back()->with('success', __('ui.flash.ticket_resolved'));
    }
}
