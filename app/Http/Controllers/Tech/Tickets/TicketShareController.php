<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tech\Tickets;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShareTicketRequest;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketPublicationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TicketShareController extends Controller
{
    public function __construct(private readonly TicketPublicationService $publication) {}

    /**
     * Creates the link, or replaces the current one. The page opens in the language the staff member uses now.
     *
     * The plaintext token is flashed for the one response that follows the redirect and is never stored: the database
     * keeps sha256(token) and the six-character hint, so this is the only moment the link can be copied (6.2, G-1).
     */
    public function store(ShareTicketRequest $request, Ticket $ticket): RedirectResponse
    {
        $link = $this->publication->share(
            $ticket,
            $request->date('expires_at'),
            app()->getLocale(),
            $request->user(),
            $request->boolean('never_expires'),
        );

        return back()
            ->with('success', __('share.flash.created'))
            ->with('share_link', [
                'url' => $link->url(),
                'hint' => $link->hint(),
                'expires_at' => $link->expiresAt?->toDateString(),
            ]);
    }

    public function destroy(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('unshare', $ticket);

        $this->publication->revoke($ticket, $request->user());

        return back()->with('success', __('share.flash.revoked'));
    }
}
