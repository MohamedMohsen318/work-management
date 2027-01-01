<?php

namespace App\Enums;

use App\Models\Traits\HasLabelsTrait;

enum TicketPriority: string
{
    use HasLabelsTrait;
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Urgent = 'urgent';

    public function label(): string
    {
        return __('enums.ticket_priority.'.$this->value);
    }
}
