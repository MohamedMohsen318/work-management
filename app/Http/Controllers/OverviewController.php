<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\OverviewService;
use App\Services\Tech\Tickets\TicketStatusCardsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OverviewController extends Controller
{
    public function __invoke(Request $request, OverviewService $overview, TicketStatusCardsService $statusCards): View
    {
        // Phase 7: the dashboard is the signed-in person's own, so a "role" in the query string is ignored.
        return view('overview', [
            'summary' => $overview->summary($request->user()),
            'mine' => $overview->personal($request->user()),
            'statusCards' => $statusCards->forUser($request->user()),
        ]);
    }
}
