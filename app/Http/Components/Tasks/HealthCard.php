<?php

declare(strict_types=1);

namespace App\Http\Components\Tasks;

use App\Services\Operations\Work\TaskInsightService;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** Deadline health card (on time / due soon / overdue / no deadline). Usage: <x-tasks.health-card /> */
class HealthCard extends Component
{
    public function __construct(private readonly TaskInsightService $insights) {}

    public function render(): View
    {
        return view('components.tasks.health-card', [
            'health' => $this->insights->forViewer(auth()->user())->health(),
            'soonDays' => TaskInsightService::SOON_DAYS,
            'riskPercent' => TaskInsightService::AT_RISK_OVERDUE_PERCENT,
            'stalledDays' => TaskInsightService::LONG_STALLED_DAYS,
        ]);
    }
}
