<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ShareTicketRequest;
use App\Models\Ticket;
use App\Services\TicketPublicationService;
use Illuminate\Http\RedirectResponse;

class TicketShareController extends Controller
{
    public function __construct(private readonly TicketPublicationService $publication) {}

    /** Creates the link, or replaces the current one. The page will open in the language the staff member uses now. */
    public function store(ShareTicketRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->publication->share($ticket, $request->date('expires_at'), app()->getLocale());

        return back()->with('success', __('share.flash.created'));
    }

    public function destroy(Ticket $ticket): RedirectResponse
    {
        $this->authorize('share', $ticket);

        $this->publication->revoke($ticket);

        return back()->with('success', __('share.flash.revoked'));
    }
}
