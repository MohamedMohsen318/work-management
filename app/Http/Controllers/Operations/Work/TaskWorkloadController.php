<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operations\Work;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Services\Operations\Work\TaskInsightService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read-only table: how much open work each person carries. */
class TaskWorkloadController extends Controller
{
    public function __construct(private readonly TaskInsightService $insights) {}

    public function __invoke(Request $request): View
    {
        $this->authorize('viewAny', Task::class);

        return view('tasks.workload', [
            'workload' => $this->insights->forViewer($request->user())->workload(),
            'overloadPoints' => TaskInsightService::OVERLOAD_POINTS,
            'wipLimit' => TaskInsightService::WIP_LIMIT,
        ]);
    }
}
