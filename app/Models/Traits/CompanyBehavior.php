<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\TicketStatus;
use App\Models\Ticket;

trait CompanyBehavior
{
    /** A company with open (not archived, not deleted) tickets cannot be deleted: the two real options are end or merge. */
    public function hasLiveTickets(): bool
    {
        return $this->tickets()->where('status', '!=', TicketStatus::Archived->value)->exists();
    }
}