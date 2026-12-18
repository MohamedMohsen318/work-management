<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\Ticket;

trait TicketCommentBehavior
{
    public function subject(): Ticket
    {
        return $this->ticket;
    }

    public function isCustomerVisible(): bool
    {
        return $this->visibility->isCustomer();
    }
}
