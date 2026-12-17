<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use App\Services\Reports\SprintReport;
use App\Services\Reports\TaskReport;
use App\Services\Reports\TicketReport;
use App\Support\ReportFilters;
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
    public function tasks(ReportFilters $f): array
    {
        return $this->tasks->build($f);
    }

    /** @return array<string, mixed> */
    public function sprints(ReportFilters $f): array
    {
        return $this->sprints->build($f);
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
