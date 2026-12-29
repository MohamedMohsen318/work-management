<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Http\Requests\StoreTicketRequest;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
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
        return view('tickets.index', [
            'tickets' => Ticket::query()->with('assignee')->latest('number')->simplePaginate(15),
        ]);
    }

    public function create(): View
    {
        return view('tickets.create', [
            'categories' => Category::query()->orderBy('name')->get(),
            'users' => User::query()->orderBy('name')->get(),
            'priorities' => TicketPriority::cases(),
        ]);
    }

    public function store(StoreTicketRequest $request): RedirectResponse
    {
        $ticket = $this->ticketService->create(
            $request->user(),
            $request->validated()
        );

        return to_route('tickets.show', $ticket);
    }

    public function show(Ticket $ticket): View
    {
        $ticket->load(['category', 'assignee', 'creator']);

        return view('tickets.show', ['ticket' => $ticket]);
    }
}
