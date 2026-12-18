<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Ticket;
use App\Models\User;
use App\Services\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

/** The only source of ticket export rows (CSV, PDF and Excel). */
final class TicketExporter
{
    public function __construct(private readonly TicketReport $report) {}

    /**
     * The same query the report page counts as "created", so drafts stay out and a file matches the page for the same
     * filters. Rows are read through TicketRows.
     *
     * @return Builder<Ticket>
     */
    public function query(ReportFilters $f, ?User $viewer = null): Builder
    {
        return $this->report->created($f, $viewer)->with(['team', 'assignees', 'company'])->orderBy('id');
    }
}
