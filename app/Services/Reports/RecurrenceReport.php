<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\ClusterScope;
use App\Models\IssueCluster;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The recurrence report (phase 7): the problems that came back, by company and system-wide.
 *
 * A cluster counts when it has more than one occurrence. Its scope is its own fact: a company cluster belongs to one
 * customer, a system cluster holds tickets from several companies at once and is listed once, with the companies it
 * hit. Closing a cluster never changes a ticket's status, so the open tickets of a cluster are read from the tickets
 * themselves.
 */
final class RecurrenceReport
{
    /** @return array<string, mixed> */
    public function build(ReportFilters $f, ?User $viewer = null): array
    {
        $clusters = IssueCluster::query()
            ->where('occurrences_count', '>', 1)
            ->whereNull('merged_into_cluster_id')
            ->when($viewer !== null, fn (Builder $q) => $q->whereHas('tickets', fn (Builder $tickets) => $tickets->visibleTo($viewer)))
            ->when($f->teamId !== null, fn (Builder $q) => $q->whereHas('tickets', fn (Builder $tickets) => $tickets->where('team_id', $f->teamId)))
            ->with('company')
            ->orderByDesc('occurrences_count')
            ->get();

        $tickets = $clusters->isEmpty() ? collect() : Ticket::query()
            ->when($viewer !== null, fn (Builder $q) => $q->visibleTo($viewer))
            ->whereIn('cluster_id', $clusters->map(fn (IssueCluster $c): int => (int) $c->getKey())->all())
            ->orderBy('occurrence_number')
            ->get()
            ->groupBy(fn (Ticket $t): int => (int) $t->cluster_id);

        /** @var Collection<int, array<string, mixed>> $rows one row per cluster, in the shape the view reads */
        $rows = $clusters->map(function (IssueCluster $cluster) use ($tickets): array {
            $group = $tickets->get((int) $cluster->getKey(), collect());

            return [
                'cluster_id' => (int) $cluster->getKey(),
                'title' => (string) $cluster->title,
                'scope' => $cluster->scope,
                'company_id' => $cluster->company_id,
                'company' => $cluster->scope === ClusterScope::System ? null : $cluster->company?->name,
                'occurrences' => (int) $cluster->occurrences_count,
                'open_tickets' => $group->filter(fn (Ticket $t): bool => $t->status->isOpen())->count(),
                'companies' => $group->pluck('company_id')->filter()->unique()->count(),
                'first_seen_at' => $cluster->first_seen_at,
                'last_seen_at' => $cluster->last_seen_at,
                'tickets' => $group->pluck('reference')->values()->all(),
            ];
        });

        $system = $rows->filter(fn (array $row): bool => $row['scope'] === ClusterScope::System)->values();
        $company = $rows->filter(fn (array $row): bool => $row['scope'] !== ClusterScope::System)
            ->sortBy(fn (array $row): string => (string) $row['company'])->values();

        return [
            'total' => $rows->count(),
            'system' => $system->all(),
            'by_company' => $company->groupBy(fn (array $row): string => (string) ($row['company'] ?? ''))
                ->map(fn ($group, string $name): array => ['company' => $name === '' ? null : $name, 'clusters' => $group->values()->all()])
                ->values()->all(),
        ];
    }
}
