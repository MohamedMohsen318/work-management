<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Enums\WorkflowOwner;
use App\Models\Ticket;
use App\Services\Reports\DurationFormatter;

/**
 * Computes how long a ticket spent with each party (Tech / Operations / Customer) by replaying its activity rows.
 * The owner of the *last* open interval keeps accumulating until the ticket is resolved (or "now").
 */
class TicketTimeService
{
    /** @return array{tech: int, operations: int, customer: int} seconds per workflow owner */
    public function breakdown(Ticket $ticket): array
    {
        $totals = [WorkflowOwner::Tech->value => 0, WorkflowOwner::Operations->value => 0, WorkflowOwner::Customer->value => 0];

        $rows = $ticket->activities()->reorder()->whereNotNull('to_status')->orderBy('created_at')->orderBy('id')->get()->values();
        $closedAt = $ticket->resolved_at ?? now();

        foreach ($rows as $index => $row) {
            $owner = $row->to_workflow_owner;

            if ($owner === null) {
                continue;
            }

            $end = $rows->get($index + 1)?->created_at ?? $closedAt;
            $totals[$owner->value] += max(0, (int) $row->created_at->diffInSeconds($end, false));
        }

        return $totals;
    }

    /** @return array{tech: string, operations: string, customer: string} */
    public function formatted(Ticket $ticket): array
    {
        $b = $this->breakdown($ticket);

        return [
            'tech' => DurationFormatter::humanize($b['tech']),
            'operations' => DurationFormatter::humanize($b['operations']),
            'customer' => DurationFormatter::humanize($b['customer']),
        ];
    }
}
