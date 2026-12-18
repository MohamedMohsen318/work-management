<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operations\Work;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreChecklistItemRequest;
use App\Http\Requests\UpdateChecklistItemRequest;
use App\Models\ChecklistItem;
use App\Models\Task;
use App\Services\Operations\Work\TaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ChecklistController extends Controller
{
    public function __construct(private readonly TaskService $tasks) {}

    public function store(StoreChecklistItemRequest $request, Task $task): RedirectResponse
    {
        $this->tasks->addChecklistItem($task, $request->validated('title'), $request->user());

        return back();
    }

    public function update(UpdateChecklistItemRequest $request, ChecklistItem $item): RedirectResponse
    {
        $this->tasks->toggleChecklistItem($item, (bool) $request->validated('is_done'), $request->user());

        return back();
    }

    public function destroy(Request $request, ChecklistItem $item): RedirectResponse
    {
        $this->authorize('update', $item->task);
        $this->tasks->removeChecklistItem($item, $request->user());

        return back();
    }
}
