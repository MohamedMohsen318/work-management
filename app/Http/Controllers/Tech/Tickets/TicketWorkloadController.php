<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tech\Tickets;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketInsightService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Ticket workload page: open-tickets card, health card and the table of open tickets per assignee. */
class TicketWorkloadController extends Controller
{
    public function __invoke(Request $request, TicketInsightService $insights): View
    {
        $this->authorize('viewAny', Ticket::class);

        return view('tickets.workload', ['workload' => $insights->workload($request->user())]);
    }
}
