<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Enums\TicketStatus;
use App\Services\Rules\InvalidStatusTransitionException;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Tech\Tickets\ShareLink;
use Carbon\CarbonInterface;

/** What may leave the building: whether a draft is ready to go live, and the client share link. */
class TicketPublicationService
{
    public function __construct(private readonly TicketShareService $shares) {}

    /** A draft goes live only when complete: description, a due date that has not passed, at least one assignee. */
    public function assertReadyToPublish(Ticket $ticket, TicketStatus $to): void
    {
        $missing = [];

        if (trim(strip_tags((string) $ticket->description)) === '') {
            $missing[] = __('ticket_drafts.missing.description');
        }

        if ($ticket->due_date === null) {
            $missing[] = __('ticket_drafts.missing.due_date');
        } elseif ($ticket->due_date->lt(now()->startOfDay())) {
            $missing[] = __('ticket_drafts.missing.due_date_past');
        }

        if ($ticket->assignees()->doesntExist()) {
            $missing[] = __('ticket_drafts.missing.assignees');
        }

        if ($missing !== []) {
            throw new InvalidStatusTransitionException(TicketStatus::Draft, $to, __('ticket_drafts.not_ready', ['missing' => implode(', ', $missing)]));
        }
    }

    public function share(Ticket $ticket, ?CarbonInterface $expiresOn, string $locale, ?User $actor = null, bool $neverExpires = false): ShareLink
    {
        return $this->shares->share($ticket, $expiresOn, $locale, $actor, $neverExpires);
    }

    public function revoke(Ticket $ticket, ?User $actor = null): Ticket
    {
        return $this->shares->revoke($ticket, $actor);
    }
}
