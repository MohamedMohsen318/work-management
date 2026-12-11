<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreLinkRequest;
use App\Models\Link;
use App\Models\Task;
use App\Models\Ticket;
use App\Services\LinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LinkController extends Controller
{
    public function __construct(private readonly LinkService $links) {}

    public function storeForTicket(StoreLinkRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->links->add($ticket, $request->validated('url'), $request->validated('title'), $request->user());

        return back()->with('success', __('ui.flash.link_added'));
    }

    public function storeForTask(StoreLinkRequest $request, Task $task): RedirectResponse
    {
        $this->links->add($task, $request->validated('url'), $request->validated('title'), $request->user());

        return back()->with('success', __('ui.flash.link_added'));
    }

    public function destroy(Request $request, Link $link): RedirectResponse
    {
        $this->authorize('attach', $link->linkable);
        $this->links->remove($link, $request->user());

        return back()->with('success', __('ui.flash.deleted'));
    }
}
