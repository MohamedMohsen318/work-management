<?php

namespace App\Enums;

use App\Traits\HasLabelsTrait;

enum TicketStatus: string
{
    use HasLabelsTrait;

    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return __('enums.ticket_status.'.$this->value);
    }
}
