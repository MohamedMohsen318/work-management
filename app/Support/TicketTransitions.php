<?php

namespace App\Support;

use App\Enums\TicketStatus;

class TicketTransitions
{
    private const MOVES = [
        'open' => ['in_progress' => 'start', 'closed' => 'close'],
        'in_progress' => ['resolved' => 'resolve', 'open' => 'return_to_open', 'closed' => 'close'],
        'resolved' => ['in_progress' => 'reject', 'closed' => 'close'],
        'closed' => ['open' => 'reopen'],
    ];

    public static function from(TicketStatus $from): array
    {
        return self::MOVES[$from->value];
    }

    public static function move(TicketStatus $from, TicketStatus $to): ?string
    {
        return self::MOVES[$from->value][$to->value] ?? null;
    }

    public static function requiresReason(string $move): bool
    {
        return in_array($move, ['close', 'reopen'], true);
    }
}
