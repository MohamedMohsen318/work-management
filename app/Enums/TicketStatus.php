<?php

namespace App\Enums;

use App\Models\Traits\HasLabelsTrait;

enum TicketStatus: string
{
    use HasLabelsTrait;

    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function transitions(): array
    {
        return match ($this) {
            self::Open => ['in_progress' => 'start', 'closed' => 'close'],
            self::InProgress => ['resolved' => 'resolve', 'open' => 'return_to_open', 'closed' => 'close'],
            self::Resolved => ['in_progress' => 'reject', 'closed' => 'close'],
            self::Closed => ['open' => 'reopen'],
        };
    }

    public function needsReasonFor(string $status): bool
    {
        return $this === self::Closed || $status === self::Closed->value;
    }

    public function label(): string
    {
        return __('enums.ticket_status.'.$this->value);
    }
}
