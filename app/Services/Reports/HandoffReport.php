<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\WorkflowOwner;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

/**
 * The handoff report (phase 7): how long each ticket sat with each workflow owner and each team inside the period.
 *
 * The intervals come from ticket_activities in one pass (HandoffLedger): every move row names the party that holds the
 * ticket from then on and the team it moved to, so no ticket's history is replayed one query at a time.
 */
final class HandoffReport
{
    public function __construct(private readonly HandoffLedger $ledger) {}

    /** @return array<string, mixed> */
    public function build(ReportFilters $f, ?User $viewer = null): array
    {
        $tickets = Ticket::query()
            ->when($viewer !== null, fn (Builder $q) => $q->visibleTo($viewer))
            ->when($f->teamId !== null, fn (Builder $q) => $q->where('tickets.team_id', $f->teamId))
            ->when($f->kind !== null, fn (Builder $q) => $q->where('tickets.kind', $f->kind))
            ->whereHas('activities', fn (Builder $q) => $q->whereBetween('created_at', [$f->from, $f->to]))
            ->with('team')
            ->orderBy('tickets.id')
            ->get(['tickets.id', 'tickets.reference', 'tickets.title', 'tickets.team_id', 'tickets.status']);

        $ledger = $this->ledger->forTickets($tickets->pluck('id')->map(static fn ($id): int => (int) $id)->all(), $f->from, $f->to);

        $owners = [WorkflowOwner::Tech->value => 0, WorkflowOwner::Operations->value => 0, WorkflowOwner::Customer->value => 0];
        $teams = [];

        foreach ($ledger as $entry) {
            foreach ($entry['owners'] as $owner => $seconds) {
                $owners[$owner] += $seconds;
            }

            foreach ($entry['teams'] as $teamId => $seconds) {
                $teams[$teamId] = ($teams[$teamId] ?? 0) + $seconds;
            }
        }

        $names = Team::query()->whereIn('id', array_keys($teams))->pluck('name', 'id');
        $count = max(1, $tickets->count());

        $byTeam = collect($teams)->map(fn (int $seconds, int $teamId): array => [
            'team_id' => $teamId,
            'name' => (string) ($names[$teamId] ?? ''),
            'hours' => round($seconds / 3600, 1),
        ])->sortByDesc('hours')->values()->all();

        return [
            'tickets' => $tickets->count(),
            'by_owner' => [
                'tech' => round($owners[WorkflowOwner::Tech->value] / 3600, 1),
                'operations' => round($owners[WorkflowOwner::Operations->value] / 3600, 1),
                'customer' => round($owners[WorkflowOwner::Customer->value] / 3600, 1),
            ],
            'average_by_owner' => [
                'tech' => round($owners[WorkflowOwner::Tech->value] / $count / 3600, 1),
                'operations' => round($owners[WorkflowOwner::Operations->value] / $count / 3600, 1),
                'customer' => round($owners[WorkflowOwner::Customer->value] / $count / 3600, 1),
            ],
            'by_team' => $byTeam,
            'rows' => $tickets->take(100)->map(fn (Ticket $ticket): array => [
                'reference' => $ticket->reference,
                'title' => $ticket->title,
                'team' => $ticket->team?->name,
                'status' => $ticket->status,
                'owners' => [
                    'tech' => round(($ledger[(int) $ticket->getKey()]['owners'][WorkflowOwner::Tech->value] ?? 0) / 3600, 1),
                    'operations' => round(($ledger[(int) $ticket->getKey()]['owners'][WorkflowOwner::Operations->value] ?? 0) / 3600, 1),
                    'customer' => round(($ledger[(int) $ticket->getKey()]['owners'][WorkflowOwner::Customer->value] ?? 0) / 3600, 1),
                ],
            ])->all(),
        ];
    }
}
