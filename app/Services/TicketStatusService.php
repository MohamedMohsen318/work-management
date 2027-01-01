<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Support\TicketTransitions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketStatusService
{
    public function movesFor(Ticket $ticket): array
    {
        $moves = [];

        foreach (TicketTransitions::from($ticket->status) as $status => $name) {
            $moves[] = [
                'status' => $status,
                'name' => $name,
                'needsReason' => TicketTransitions::requiresReason($name),
            ];
        }

        return $moves;
    }

    public function move(Ticket $ticket, TicketStatus $to, TicketStatus $expected, ?string $reason): Ticket
    {
        return DB::transaction(function () use ($ticket, $to, $expected, $reason) {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);

            if ($locked->status !== $expected) {
                throw ValidationException::withMessages(['status' => __('tickets.errors.stale')]);
            }

            $move = TicketTransitions::move($locked->status, $to);

            if ($move === null) {
                throw ValidationException::withMessages(['status' => __('tickets.errors.invalid_move')]);
            }

            if (TicketTransitions::requiresReason($move) && mb_strlen((string) $reason) < 10) {
                throw ValidationException::withMessages(['reason' => __('tickets.errors.reason_required')]);
            }

            $locked->update(['status' => $to]);

            return $locked;
        });
    }
}
