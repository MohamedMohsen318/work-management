<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use App\Services\Reports\CompanyReport;
use App\Services\Reports\HandoffReport;
use App\Services\Reports\RecurrenceReport;
use App\Services\Reports\ReportFilters;
use App\Services\Reports\SprintReport;
use App\Services\Reports\SystemReport;
use App\Services\Reports\TaskReport;
use App\Services\Reports\TicketReport;
use Illuminate\Database\Eloquent\Builder;

/**
 * The entry point of the performance reports. The work is in TicketReport, TaskReport and SprintReport (their
 * arithmetic in ReportMetrics); this class only keeps the public methods the controllers and tests call.
 * Every figure is derived from the operational tables: there is no separate reporting store.
 */
class ReportService
{
    public function __construct(
        private readonly TicketReport $tickets,
        private readonly TaskReport $tasks,
        private readonly SprintReport $sprints,
        private readonly CompanyReport $companies,
        private readonly RecurrenceReport $recurrences,
        private readonly SystemReport $systems,
        private readonly HandoffReport $handoffs,
    ) {}

    /** @return array<string, mixed> */
    /**
     * The ticket report, scoped to what the viewer may see (R-01: the scoping lives here, not in a controller).
     */
    public function tickets(ReportFilters $f, ?User $viewer = null): array
    {
        return $this->tickets->build($f, $viewer);
    }

    /** @return array<string, mixed> */
    public function tasks(ReportFilters $f, ?User $viewer = null): array
    {
        return $this->tasks->build($f, $viewer);
    }

    /** @return array<string, mixed> */
    public function sprints(ReportFilters $f, ?User $viewer = null): array
    {
        return $this->sprints->build($f, $viewer);
    }

    /**
     * The company report (phase 7): tickets per company, open and closed, average resolution time, recurrences and
     * customer updates. Scoped to the viewer like every other report.
     *
     * @return array<string, mixed>
     */
    public function companies(ReportFilters $f, ?User $viewer = null): array
    {
        return $this->companies->build($f, $viewer);
    }

    /**
     * The recurrence report (phase 7): the clusters that came back more than once, by company and system-wide.
     *
     * @return array<string, mixed>
     */
    public function recurrences(ReportFilters $f, ?User $viewer = null): array
    {
        return $this->recurrences->build($f, $viewer);
    }

    /**
     * The system report (phase 7): the general tickets over time, by cluster and by team.
     *
     * @return array<string, mixed>
     */
    public function systems(ReportFilters $f, ?User $viewer = null): array
    {
        return $this->systems->build($f, $viewer);
    }

    /**
     * The handoff report (phase 7): the time each ticket sat with each workflow owner and each team.
     *
     * @return array<string, mixed>
     */
    public function handoffs(ReportFilters $f, ?User $viewer = null): array
    {
        return $this->handoffs->build($f, $viewer);
    }

    /**
     * The tickets created in the period: what the report counts as "created". The exports read it through
     * TicketExporter::query().
     *
     * @return Builder<Ticket>
     */
    public function ticketsCreated(ReportFilters $f, ?User $viewer = null): Builder
    {
        return $this->tickets->created($f, $viewer);
    }
}
