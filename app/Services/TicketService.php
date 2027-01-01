<?php

namespace App\Services;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TicketCounter;
use App\Models\User;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketService
{
    public function paginate(): Paginator
    {
        return Ticket::query()->with('assignee')->latest('number')->simplePaginate(15);
    }

    public function details(Ticket $ticket): Ticket
    {
        return $ticket->load(['category', 'assignee', 'creator']);
    }

    public function formOptions(): array
    {
        return [
            'categories' => Category::query()->orderBy('name')->get(),
            'users' => User::query()->orderBy('name')->get(),
            'priorities' => TicketPriority::cases(),
        ];
    }

    public function summaryFor(User $user): array
    {
        return [
            'openCount' => Ticket::query()->where('status', TicketStatus::Open)->count(),
            'assignedCount' => Ticket::query()->where('assignee_id', $user->id)->count(),
            'createdCount' => Ticket::query()->where('created_by', $user->id)->count(),
            'latest' => Ticket::query()->latest('number')->limit(5)->get(),
        ];
    }

    public function create(User $user, array $data): Ticket
    {
        TicketCounter::query()->insertOrIgnore(['id' => 1, 'next_number' => 1]);

        return DB::transaction(function () use ($user, $data) {
            return Ticket::create([
                ...$data,
                'number' => TicketCounter::takeNumber(),
                'status' => TicketStatus::Open,
                'created_by' => $user->id,
            ]);
        }, attempts: 3);
    }

    public function update(Ticket $ticket, array $data): void
    {
        $ticket->update($data);
    }

    public function changeStatus(Ticket $ticket, TicketStatus $status, TicketStatus $expected, ?string $reason): void
    {
        DB::transaction(function () use ($ticket, $status, $expected, $reason) {
            $current = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);

            if ($current->status !== $expected) {
                $this->reject('stale');
            }

            if (! array_key_exists($status->value, $current->status->transitions())) {
                $this->reject('invalid_move');
            }

            if ($current->status->needsReasonFor($status->value) && mb_strlen((string) $reason) < 10) {
                $this->reject('reason_required');
            }

            $current->update(['status' => $status]);
        });
    }

    private function reject(string $error): never
    {
        throw ValidationException::withMessages(['status' => __('tickets.errors.'.$error)]);
    }
}
