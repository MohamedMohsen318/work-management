<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Task;
use App\Services\TaskInsightService;
use Illuminate\View\View;

/** Read-only table: how much open work each person carries. */
class TaskWorkloadController extends Controller
{
    public function __invoke(TaskInsightService $insights): View
    {
        $this->authorize('viewAny', Task::class);

        return view('tasks.workload', [
            'workload' => $insights->forViewer(auth()->user())->workload(),
            'overloadPoints' => TaskInsightService::OVERLOAD_POINTS,
            'wipLimit' => TaskInsightService::WIP_LIMIT,
        ]);
    }
}
