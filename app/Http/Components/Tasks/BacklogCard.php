<?php

declare(strict_types=1);

namespace App\Http\Components\Tasks;

use App\Services\Operations\Work\TaskInsightService;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class BacklogCard extends Component
{
    public function __construct(private readonly TaskInsightService $insights) {}

    public function render(): View
    {
        return view('components.tasks.backlog-card', ['stats' => $this->insights->forViewer(auth()->user())->backlogCard()]);
    }
}
