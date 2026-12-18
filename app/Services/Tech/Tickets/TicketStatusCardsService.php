<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

class TicketStatusCardsService
{
    /** @return array{draft: int, archived: int} */
    public function forUser(User $user): array
    {
        $counts = Ticket::query()
            ->visibleTo($user)
            ->selectRaw('status, count(*) as total')
            ->whereIn('status', TicketStatus::notOpenValues())
            ->where(fn ($query) => $query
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
