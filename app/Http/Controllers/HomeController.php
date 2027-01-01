<?php

namespace App\Http\Controllers;

use App\Services\TicketService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __construct(
        private readonly TicketService $ticketService
    ) {}

    public function __invoke(Request $request): View
    {
        return view('home', $this->ticketService->summaryFor($request->user()));
    }
}
