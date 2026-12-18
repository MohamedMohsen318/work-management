<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\ClusterScope;
use App\Enums\CompanyStatus;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\IssueCluster;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The company report (phase 7): the customer side of the work, one row per company.
 *
 * Columns: the tickets of the company that are open right now, the ones closed inside the period, the average time
 * from opening to closing for those closed tickets, how many recurring problems (clusters with more than one
 * occurrence) the company has, and how many customer-visible updates were written on its tickets in the period.
 *
 * The general tickets, which belong to no company, are one row of their own with the same shape, so the totals always
 * reconcile with the ticket report instead of quietly dropping them.
 */
final class CompanyReport
{
    /** @return array{rows: list<array<string, mixed>>, totals: array<string, mixed>} */
    public function build(ReportFilters $f, ?User $viewer = null): array
    {
        $base = Ticket::query()
            ->when($viewer !== null, fn (Builder $q) => $q->visibleTo($viewer))
            ->where('tickets.status', '!=', TicketStatus::Draft->value)
            ->when($f->teamId !== null, fn (Builder $q) => $q->where('tickets.team_id', $f->teamId))
            ->when($f->kind !== null, fn (Builder $q) => $q->where('tickets.kind', $f->kind));

        $touched = (clone $base)->where(function (Builder $q) use ($f): void {
            $q->whereBetween('tickets.created_at', [$f->from, $f->to])
                ->orWhereBetween('tickets.resolved_at', [$f->from, $f->to]);
        });

        $companyIds = (clone $touched)->whereNotNull('tickets.company_id')->distinct()
            ->pluck('tickets.company_id')->map(static fn ($id): int => (int) $id)->all();

        $open = $this->countsBy((clone $base)->open()->selectRaw('tickets.company_id as company_id, count(*) as total')->groupBy('tickets.company_id'));

        $closed = (clone $base)->whereBetween('tickets.resolved_at', [$f->from, $f->to])
            ->selectRaw('tickets.company_id as company_id, count(*) as total, avg(timestampdiff(second, tickets.created_at, tickets.resolved_at)) as seconds')
            ->groupBy('tickets.company_id')->toBase()->get()
            ->keyBy(static fn (object $row): string => (string) ($row->company_id ?? 'none'));

        $recurrences = $companyIds === [] ? [] : $this->countsBy(
            IssueCluster::query()
                ->where('scope', ClusterScope::Company->value)
                ->where('occurrences_count', '>', 1)
                ->whereNull('merged_into_cluster_id')
                ->whereIn('company_id', $companyIds)
                ->selectRaw('company_id, count(*) as total')->groupBy('company_id'),
        );

        $updates = $this->countsBy(
            TicketComment::query()
                ->where('visibility', 'customer')
                ->whereBetween('ticket_comments.created_at', [$f->from, $f->to])
                ->join('tickets', 'tickets.id', '=', 'ticket_comments.ticket_id')
                ->when($viewer !== null, fn ($q) => $q->whereIn('tickets.id', Ticket::query()->visibleTo($viewer)->select('tickets.id')))
                ->when($f->teamId !== null, fn ($q) => $q->where('tickets.team_id', $f->teamId))
                ->selectRaw('tickets.company_id as company_id, count(*) as total')
                ->groupBy('tickets.company_id'),
        );

        $names = Company::query()->withTrashed()->whereIn('id', $companyIds)->get()
            ->keyBy(static fn (Company $company): int => (int) $company->getKey());

        $rows = [];

        foreach ($companyIds as $id) {
            $company = $names->get($id);
            $rows[] = $this->row($id, $company?->name, $company?->status, $open, $closed, $recurrences, $updates);
        }

        if ((clone $touched)->whereNull('tickets.company_id')->exists()) {
            $rows[] = $this->row(null, __('company.general'), null, $open, $closed, $recurrences, $updates);
        }

        usort($rows, static fn (array $a, array $b): int => ($b['open'] + $b['closed']) <=> ($a['open'] + $a['closed']));

        return ['rows' => $rows, 'totals' => $this->totals($rows)];
    }

    /**
     * A grouped count as a plain map keyed by the company id, with "none" for the general tickets.
     *
     * @param  Builder|\Illuminate\Database\Query\Builder  $query
     * @return array<string, int>
     */
    private function countsBy(mixed $query): array
    {
        $rows = $query instanceof Builder ? $query->toBase()->get() : $query->get();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) ($row->company_id ?? 'none')] = (int) $row->total;
        }

        return $counts;
    }

    /**
     * @param  array<string, int>  $open
     * @param  Collection<string, \stdClass>  $closed
     * @param  array<string, int>  $recurrences
     * @param  array<string, int>  $updates
     * @return array<string, mixed>
     */
    private function row(?int $companyId, ?string $name, ?CompanyStatus $status, array $open, $closed, array $recurrences, array $updates): array
    {
        $key = (string) ($companyId ?? 'none');
        $closedRow = $closed->get($key);
        $closedCount = (int) ($closedRow->total ?? 0);

        return [
            'company_id' => $companyId,
            'name' => $name ?? __('company.general'),
            'status' => $status,
            'open' => (int) ($open[$key] ?? 0),
            'closed' => $closedCount,
            'average_hours' => $closedCount === 0 ? null : round(((float) $closedRow->seconds) / 3600, 1),
            'recurrences' => (int) ($recurrences[$key] ?? 0),
            'customer_updates' => (int) ($updates[$key] ?? 0),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function totals(array $rows): array
    {
        $hours = array_values(array_filter(
            array_map(static fn (array $row): ?float => $row['average_hours'], $rows),
            static fn (?float $hours): bool => $hours !== null,
        ));

        return [
            'companies' => count($rows),
            'open' => array_sum(array_map(static fn (array $row): int => (int) $row['open'], $rows)),
            'closed' => array_sum(array_map(static fn (array $row): int => (int) $row['closed'], $rows)),
            'average_hours' => $hours === [] ? null : round(array_sum($hours) / count($hours), 1),
            'recurrences' => array_sum(array_map(static fn (array $row): int => (int) $row['recurrences'], $rows)),
            'customer_updates' => array_sum(array_map(static fn (array $row): int => (int) $row['customer_updates'], $rows)),
        ];
    }
}
