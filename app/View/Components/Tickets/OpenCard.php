<?php

declare(strict_types=1);

namespace App\View\Components\Tickets;

use App\Services\TicketInsightService;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** Open-tickets counter card (the tickets twin of the tasks backlog card). Usage: <x-tickets.open-card /> */
class OpenCard extends Component
{
    public function __construct(private readonly TicketInsightService $insights) {}

    public function render(): View
    {
        return view('components.tickets.open-card', ['stats' => $this->insights->openCard(auth()->user())]);
    }
}
