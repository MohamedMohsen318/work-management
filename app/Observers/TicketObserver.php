<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\TicketActivityAction;
use App\Models\Ticket;
use App\Services\Activity\ActivityDiff;
use App\Services\Activity\ActivityRecorder;
use Illuminate\Support\Str;

class TicketObserver
{
    private const AUDITED = ['title', 'description', 'due_date', 'category'];

    public function __construct(private readonly ActivityRecorder $activity) {}

    public function creating(Ticket $ticket): void
    {
        if (blank($ticket->getAttributes()['reference'] ?? null)) {
            $ticket->reference = Ticket::PENDING_REFERENCE_PREFIX.Str::random(19);
        }
    }

    public function created(Ticket $ticket): void
    {
        $ticket->assignReference();

        $this->activity->record($ticket, TicketActivityAction::Created, null, [
            'reference' => $ticket->reference, 'title' => $ticket->title, 'priority' => $ticket->priority->value,
        ]);
    }

    public function updated(Ticket $ticket): void
    {
        $changes = ActivityDiff::changes($ticket, self::AUDITED);

        if ($changes !== []) {
            $this->activity->record($ticket, TicketActivityAction::Updated, null, ['changes' => $changes]);
        }
    }

    public function deleted(Ticket $ticket): void
    {
        $this->activity->record($ticket, TicketActivityAction::Deleted, null, ['reference' => $ticket->reference]);
    }
}
