<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

/**
 * The two cards above the tickets list: the viewer's OWN drafts (a draft is private to its creator) and every
 * archived ticket the viewer may see (Ticket::visibleTo). Neither is part of the open counters, which is why they
 * get their own numbers.
 */
class TicketStatusCardsService
{
    /** @return array{draft: int, archived: int} */
    public function forUser(User $user): array
    {
        $counts = Ticket::query()
            ->visibleTo($user)
            ->selectRaw('status, count(*) as total')
            ->whereIn('status', TicketStatus::notOpenValues())
            ->where(fn ($query) => $query // a draft counts for its creator only
                ->where('status', '!=', TicketStatus::Draft->value)
                ->orWhere('created_by', $user->getKey()))
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'draft' => (int) ($counts[TicketStatus::Draft->value] ?? 0),
            'archived' => (int) ($counts[TicketStatus::Archived->value] ?? 0),
        ];
    }
}
