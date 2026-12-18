<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreTicketCommentRequest;
use App\Models\Ticket;
use App\Services\TicketCommentService;
use Illuminate\Http\RedirectResponse;

/** Writing an internal note or a customer update on a ticket (paper 2.7.1). */
class TicketCommentController extends Controller
{
    public function __construct(private readonly TicketCommentService $comments) {}

    public function store(StoreTicketCommentRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->comments->add(
            $ticket,
            (string) $request->validated('body'),
            $request->user(),
            $request->visibility(),
            (array) $request->file('files', []),
        );

        return back()->with('success', __('ui.flash.comment_added'));
    }
}
