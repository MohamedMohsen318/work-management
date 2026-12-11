<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\ActivityEvent;
use App\Models\Ticket;
use App\Services\ActivityLogService;

/**
 * Cross-cutting audit for tickets. Status / priority / assignee changes are logged by TicketService
 * (they carry more meaning); everything else is captured here regardless of the entry point.
 */
class TicketObserver
{
    private const AUDITED = ['title', 'description', 'due_date', 'team_id', 'category_id', 'needs_tech'];

    public function __construct(private readonly ActivityLogService $activity) {}

    public function created(Ticket $ticket): void
    {
        $this->activity->log($ticket, ActivityEvent::Created, [
            'reference' => $ticket->reference, 'title' => $ticket->title, 'priority' => $ticket->priority->value,
        ]);
    }

    public function updated(Ticket $ticket): void
    {
        $this->activity->logChanges($ticket, self::AUDITED);
    }

    public function deleted(Ticket $ticket): void
    {
        $this->activity->log($ticket, ActivityEvent::Deleted, ['reference' => $ticket->reference]);
    }
}
