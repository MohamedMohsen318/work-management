<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreCommentRequest;
use App\Models\Comment;
use App\Models\Task;
use App\Models\Ticket;
use App\Services\CommentService;
use Illuminate\Http\RedirectResponse;

class CommentController extends Controller
{
    public function __construct(private readonly CommentService $comments) {}

    public function storeForTicket(StoreCommentRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->comments->add($ticket, $request->validated('body'), $request->user());

        return back()->with('success', __('ui.flash.comment_added'));
    }

    public function storeForTask(StoreCommentRequest $request, Task $task): RedirectResponse
    {
        $this->comments->add($task, $request->validated('body'), $request->user());

        return back()->with('success', __('ui.flash.comment_added'));
    }

    public function destroy(Comment $comment): RedirectResponse
    {
        $this->authorize('delete', $comment);
        $this->comments->delete($comment);

        return back()->with('success', __('ui.flash.deleted'));
    }
}
