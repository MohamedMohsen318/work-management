<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketCounter;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketService
{
    private const MAX_ATTEMPTS = 3;

    public function create(User $user, array $data): Ticket
    {
        TicketCounter::ensureRowExists();

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(function () use ($user, $data) {
                    $number = $this->nextNumber();

                    return $this->createTicket($user, $data, $number);
                }, attempts: 3);
            } catch (UniqueConstraintViolationException) {
                TicketCounter::syncWithTickets();
            }
        }

        throw ValidationException::withMessages([
            'number' => __('tickets.errors.number_unavailable'),
        ]);
    }

    private function createTicket(User $user, array $data, int $number): Ticket
    {
        return Ticket::create(array_merge($data, [
            'number' => $number,
            'status' => $data['status'] ?? TicketStatus::Open,
            'created_by' => $user->id,
        ]));
    }

    protected function nextNumber(): int
    {
        $counter = TicketCounter::query()
            ->lockForUpdate()
            ->findOrFail(1);

        $number = $counter->next_number;

        $counter->update([
            'next_number' => $number + 1,
        ]);

        return $number;
    }
}
