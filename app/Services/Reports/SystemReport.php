<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\ClusterScope;
use App\Enums\TicketStatus;
use App\Models\IssueCluster;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Support\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

/**
 * The system report (phase 7): the general tickets, the ones that belong to no customer.
 *
 * It answers the question a system outage asks: how many general tickets came in over time, which clusters they sit
 * on, and which team they landed in. One outage that hit ten companies is one line of the cluster table with the ten
 * linked tickets, not ten lines.
 */
final class SystemReport
{
    /** @return array<string, mixed> */
    public function build(ReportFilters $f, ?User $viewer = null): array
    {
        $base = Ticket::query()
            ->when($viewer !== null, fn (Builder $q) => $q->visibleTo($viewer))
            ->where('tickets.kind', 'general')
            ->where('tickets.status', '!=', TicketStatus::Draft->value)
            ->when($f->teamId !== null, fn (Builder $q) => $q->where('tickets.team_id', $f->teamId));

        $created = (clone $base)->whereBetween('tickets.created_at', [$f->from, $f->to]);

        $counts = (clone $created)->get(['tickets.created_at'])->countBy(fn (Ticket $t): string => $t->created_at->format('Y-m-d'));

        $labels = $series = [];

        for ($day = $f->from; $day->lessThanOrEqualTo($f->to); $day = $day->addDay()) {
            $labels[] = $day->format('M j');
            $series[] = (int) ($counts[$day->format('Y-m-d')] ?? 0);
        }

        $tickets = (clone $created)->with(['team', 'cluster'])->get();

        $byTeam = $tickets->groupBy(fn (Ticket $t): string => (string) ($t->team?->name ?? ''))
            ->map(fn ($group, string $name): array => ['team' => $name === '' ? null : $name, 'count' => $group->count()])
            ->sortByDesc('count')->values()->all();

        $clusters = IssueCluster::query()
            ->where('scope', ClusterScope::System->value)
            ->whereIn('id', $tickets->pluck('cluster_id')->filter()->unique()->all())
            ->get()
            ->keyBy(fn (IssueCluster $cluster): int => (int) $cluster->getKey());

        $byCluster = $tickets->filter(fn (Ticket $t): bool => $t->cluster_id !== null)
            ->groupBy(fn (Ticket $t): int => (int) $t->cluster_id)
            ->map(function ($group, int $clusterId) use ($clusters): array {
                $cluster = $clusters->get($clusterId);

                return [
                    'cluster_id' => $clusterId,
                    'title' => $cluster instanceof IssueCluster ? $cluster->title : __('reports.by_cluster.none'),
                    'occurrences' => $cluster instanceof IssueCluster ? (int) $cluster->occurrences_count : $group->count(),
                    'companies' => $group->pluck('company_id')->filter()->unique()->count(),
                    'count' => $group->count(),
                    'tickets' => $group->pluck('reference')->values()->all(),
                ];
            })
            ->sortByDesc('count')->values()->all();

        return [
            'total' => $tickets->count(),
            'over_time' => ['labels' => $labels, 'counts' => $series],
            'by_cluster' => $byCluster,
            'by_team' => $byTeam,
            'teams' => Team::query()->orderBy('name')->get(['id', 'name']),
        ];
    }
}
