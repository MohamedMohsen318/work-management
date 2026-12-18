<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tech\Tickets;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeTicketStatusRequest;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketService;
use Illuminate\Http\RedirectResponse;

class TicketStatusController extends Controller
{
    public function update(ChangeTicketStatusRequest $request, Ticket $ticket, TicketService $tickets): RedirectResponse
    {
        $teamId = $request->filled('handoff_team_id') ? (int) $request->validated('handoff_team_id') : null;
        $note = $request->filled('note') ? (string) $request->validated('note') : null;
        $reason = $request->filled('closure_reason') ? (string) $request->validated('closure_reason') : null;

        $tickets->changeStatus($ticket, TicketStatus::from($request->validated('status')), $request->user(), $teamId, $note, $reason);

        return back()->with('success', __('ui.flash.status_updated'));
    }
}
