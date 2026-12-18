<?php

declare(strict_types=1);

namespace App\Observers;

use App\Services\Activity\ActivityRecorder;
use App\Enums\TicketActivityAction;
use App\Models\Ticket;
use App\Services\Activity\ActivityDiff;
use Illuminate\Support\Str;

/**
 * Cross-cutting audit for tickets. Status / priority / assignee changes are logged by the ticket services (they carry
 * more meaning); everything else is captured here regardless of the entry point.
 *
 * only the columns with no semantic action of their own stay in the generic diff. team_id is team_changed
 * and needs_tech is reclassified, both written by TicketService, so one column never produces two rows.
 */
class TicketObserver
{
    private const AUDITED = ['title', 'description', 'due_date', 'category'];

    public function __construct(private readonly ActivityRecorder $activity) {}

    public function creating(Ticket $ticket): void
    {
        if (blank($ticket->getAttributes()['reference'] ?? null)) { // the column is required and the id is not known yet
            $ticket->reference = Ticket::PENDING_REFERENCE_PREFIX.Str::random(19);
        }
    }

    public function created(Ticket $ticket): void
    {
        $ticket->assignReference(); // before the audit row, so it never stores a placeholder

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
