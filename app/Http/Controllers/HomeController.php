<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $userId = $request->user()->id;

        return view('home', [
            'openCount' => Ticket::query()->where('status', TicketStatus::Open)->count(),
            'assignedCount' => Ticket::query()->where('assignee_id', $userId)->count(),
            'createdCount' => Ticket::query()->where('created_by', $userId)->count(),
            'latest' => Ticket::query()->latest('number')->limit(5)->get(),
        ]);
    }
}
