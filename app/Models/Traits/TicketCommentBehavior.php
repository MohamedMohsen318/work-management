<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\Ticket;

trait TicketCommentBehavior
{
    /** The item this comment belongs to, so a service that serves both subjects can name it once. */
    public function subject(): Ticket
    {
        return $this->ticket;
    }

    public function isCustomerVisible(): bool
    {
        return $this->visibility->isCustomer();
    }
}
