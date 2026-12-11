<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ResolutionResult;
use App\Http\Requests\ResolveTicketRequest;
use App\Models\Ticket;
use App\Services\TicketService;
use Illuminate\Http\RedirectResponse;

class TicketResolutionController extends Controller
{
    public function store(ResolveTicketRequest $request, Ticket $ticket, TicketService $tickets): RedirectResponse
    {
        $tickets->resolve($ticket, ResolutionResult::from($request->validated('result')), $request->validated('summary'), $request->user());

        return back()->with('success', __('ui.flash.ticket_resolved'));
    }
}
