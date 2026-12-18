<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Models\Ticket;
use Carbon\CarbonInterface;

final readonly class ShareLink
{
    public function __construct(
        public Ticket $ticket,
        public string $token,
        public ?CarbonInterface $expiresAt,
    ) {}

    public function url(): string
    {
        return route('public-ticket', ['token' => $this->token]);
    }

    public function hint(): string
    {
        return substr($this->token, -TicketShareService::HINT_LENGTH);
    }
}
