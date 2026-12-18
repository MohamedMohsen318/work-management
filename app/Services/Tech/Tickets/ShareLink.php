<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketShareService;
use Carbon\CarbonInterface;

/**
 * A link that was just minted. The plaintext token exists only here, for the request that created it: the database
 * holds sha256(token) and the six-character hint, and nothing turns either of those back into this string (8.6).
 */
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
