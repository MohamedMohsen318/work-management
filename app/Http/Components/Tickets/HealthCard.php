<?php

declare(strict_types=1);

namespace App\Http\Components\Tickets;

use App\Services\Tech\Tickets\TicketInsightService;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class HealthCard extends Component
{
    public function __construct(private readonly TicketInsightService $insights) {}

    public function render(): View
    {
        return view('components.tickets.health-card', [
            'health' => $this->insights->health(auth()->user()),
            'soonDays' => TicketInsightService::SOON_DAYS,
            'riskPercent' => TicketInsightService::AT_RISK_OVERDUE_PERCENT,
            'stalledDays' => TicketInsightService::LONG_STALLED_DAYS,
        ]);
    }
}
