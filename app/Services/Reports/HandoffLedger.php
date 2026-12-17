<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\WorkflowOwner;
use App\Models\TicketActivity;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * How long each ticket sat with each workflow owner and each team, read from ticket_activities in one pass (phase 7).
 *
 * The columns phase 4 put on the activity rows exist for exactly this: from_workflow_owner, to_workflow_owner,
 * from_team_id and to_team_id. Every move writes one row, so the row that starts an interval already names the party
 * that holds the ticket from then on, and the next row of the same ticket closes it. Nothing is replayed per ticket
 * and no status vocabulary is consulted, which is what the old waiting counters did once per ticket.
 *
 * Two rules keep the sum honest:
 *   - an interval that starts before $from or ends after $to is clipped to the window, so a period never counts time
 *     it did not cover;
 *   - a row whose to_workflow_owner is null (on_hold, resolved, draft, archived) opens an interval that belongs to
 *     nobody, so the clock stops there, exactly as TicketStatus::owner() says.
 */
final class HandoffLedger
{
    /**
     * @param  list<int>  $ticketIds
     * @return array<int, array{owners: array{tech: int, operations: int, customer: int}, teams: array<int, int>}>
     *                                                                                                             seconds per owner and per team, keyed by ticket id
     */
    public function forTickets(array $ticketIds, CarbonInterface $from, CarbonInterface $to): array
    {
        if ($ticketIds === []) {
            return [];
        }

        $rows = TicketActivity::query()
            ->whereIn('ticket_id', $ticketIds)
            ->where('created_at', '<=', $to)
            ->orderBy('ticket_id')->orderBy('created_at')->orderBy('id')
            ->get(['ticket_id', 'created_at', 'to_workflow_owner', 'to_team_id']);

        $ledger = [];

        foreach ($rows->groupBy('ticket_id') as $ticketId => $ticketRows) {
            $ledger[(int) $ticketId] = $this->walk($ticketRows, $from, $to);
        }

        return $ledger;
    }

    /**
     * @param  Collection<int, TicketActivity>  $rows  one ticket's rows, oldest first
     * @return array{owners: array{tech: int, operations: int, customer: int}, teams: array<int, int>}
     */
    private function walk(Collection $rows, CarbonInterface $from, CarbonInterface $to): array
    {
        $owners = [WorkflowOwner::Tech->value => 0, WorkflowOwner::Operations->value => 0, WorkflowOwner::Customer->value => 0];
        $teams = [];

        $ordered = $rows->values();

        foreach ($ordered as $index => $row) {
            $start = $row->created_at->greaterThan($from) ? $row->created_at : $from;
            $next = $ordered->get($index + 1)?->created_at;
            $end = $next !== null && $next->lessThan($to) ? $next : $to;

            $seconds = max(0, (int) $start->diffInSeconds($end, false));

            if ($seconds === 0) {
                continue;
            }

            $owner = $row->to_workflow_owner;

            if ($owner instanceof WorkflowOwner) {
                $owners[$owner->value] += $seconds;
            }

            if ($row->to_team_id !== null) {
                $teams[(int) $row->to_team_id] = ($teams[(int) $row->to_team_id] ?? 0) + $seconds;
            }
        }

        return ['owners' => $owners, 'teams' => $teams];
    }
}
