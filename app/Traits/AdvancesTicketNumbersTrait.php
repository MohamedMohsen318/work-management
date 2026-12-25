<?php

namespace App\Traits;

use App\Models\Ticket;

trait AdvancesTicketNumbersTrait
{
    public static function ensureRowExists(): void
    {
        static::query()->insertOrIgnore(['id' => 1, 'next_number' => 1]);
    }

    public static function advancePast(int $number): void
    {
        static::ensureRowExists();

        static::query()
            ->whereKey(1)
            ->where('next_number', '<=', $number)
            ->update(['next_number' => $number + 1]);
    }

    public static function syncWithTickets(): void
    {
        static::advancePast((int) Ticket::query()->max('number'));
    }
}
