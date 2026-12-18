<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\TicketStatus;

trait CompanyBehavior
{
    public function hasLiveTickets(): bool
    {
        return $this->tickets()->where('status', '!=', TicketStatus::Archived->value)->exists();
    }
}
