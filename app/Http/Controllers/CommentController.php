<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CommentVisibility;
use App\Models\TaskComment;
use App\Models\TicketComment;
use App\Services\Operations\Work\TaskCommentService;
use App\Services\Tech\Tickets\TicketCommentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The three acts that belong to a comment whichever item it hangs on: edit its words, move it between
 * the two ticket threads, delete it. Writing a comment is the per-subject controller's job, because only a ticket
 * comment has a visibility to choose; these three keep the route names the application already used
 * (comments.destroy) so nothing that links to a comment has to change.
 *
 * The comment arrives already resolved by the "comment" route binding, which looks in both tables.
 */
class CommentController extends Controller
{
    public function __construct(
        private readonly TicketCommentService $ticketComments,
        private readonly TaskCommentService $taskComments,
    ) {}

    public function update(Request $request, TicketComment|TaskComment $comment): RedirectResponse
    {
        $this->authorize('update', $comment);

        $body = (string) $request->validate(['body' => ['required', 'string', 'max:5000']])['body'];

        if ($comment instanceof TicketComment) {
            $this->ticketComments->edit($comment, $body, $request->user());
        } else {
            $this->taskComments->edit($comment, $body, $request->user());
        }

        return back()->with('success', __('ui.flash.comment_updated'));
    }

    public function visibility(Request $request, TicketComment|TaskComment $comment): RedirectResponse
    {
        // Only a ticket comment has a thread to move; a task comment id is not a page that exists.
        abort_unless($comment instanceof TicketComment, 404);

        $this->authorize('changeVisibility', $comment);

        $value = (string) $request->validate(['visibility' => ['required', 'in:internal,customer']])['visibility'];

        $this->ticketComments->changeVisibility($comment, CommentVisibility::from($value), $request->user());

        return back()->with('success', __('ui.flash.comment_visibility_changed'));
    }

    public function destroy(Request $request, TicketComment|TaskComment $comment): RedirectResponse
    {
        $this->authorize('delete', $comment);

        if ($comment instanceof TicketComment) {
            $this->ticketComments->delete($comment, $request->user());
        } else {
            $this->taskComments->delete($comment, $request->user());
        }

        return back()->with('success', __('ui.flash.deleted'));
    }
}
