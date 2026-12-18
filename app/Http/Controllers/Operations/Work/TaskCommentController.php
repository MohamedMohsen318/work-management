<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operations\Work;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTaskCommentRequest;
use App\Models\Task;
use App\Services\Operations\Work\TaskCommentService;
use Illuminate\Http\RedirectResponse;

/** Writing a comment on a task. A task has one thread: the work is internal. */
class TaskCommentController extends Controller
{
    public function __construct(private readonly TaskCommentService $comments) {}

    public function store(StoreTaskCommentRequest $request, Task $task): RedirectResponse
    {
        $this->comments->add(
            $task,
            (string) $request->validated('body'),
            $request->user(),
            (array) $request->file('files', []),
        );

        return back()->with('success', __('ui.flash.comment_added'));
    }
}
