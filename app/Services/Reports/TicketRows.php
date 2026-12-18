<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Ticket;
use App\Services\Content\RichText;

/**
 * The one description of an exported ticket row: its columns, its labels and its cells. The CSV, the PDF and the
 * Excel file all read the same Ticket (from TicketExporter::query()) through this class.
 */
final class TicketRows
{
    /** The declared columns of the PDF and Excel export, in order; each is also the key of its label in report_export.php. */
    public const COLUMNS = ['number', 'title', 'team', 'company', 'kind', 'cluster', 'category', 'priority', 'status', 'assignees', 'created', 'resolved', 'description', 'closure_reason'];

    /** The CSV has had these English headers (and no description) since it was first shipped; they are not translated or renamed. */
    public const CSV_HEADERS = [
        'number' => 'Ticket ID', 'title' => 'Title', 'team' => 'Team', 'company' => 'Company', 'kind' => 'Kind', 'cluster' => 'Cluster',
        'category' => 'Category', 'priority' => 'Priority', 'status' => 'Status', 'assignees' => 'Assignees', 'created' => 'Created', 'resolved' => 'Resolved',
    ];

    /** @return array<string, string> column => label in the current locale */
    public function labels(): array
    {
        $labels = [];

        foreach (self::COLUMNS as $column) {
            $labels[$column] = __('report_export.'.$column);
        }

        return $labels;
    }

    /** @return array<string, string> column => translated text, for the PDF and the Excel file */
    public function display(Ticket $t): array
    {
        return [
            'number' => $t->reference,
            'title' => $t->title,
            'team' => $t->team->name,
            'company' => $this->companyLabel($t),
            'kind' => $this->kindLabel($t),
            'cluster' => $this->clusterLabel($t),
            'category' => $t->category->label(),
            'priority' => $t->priority->label(),
            'status' => $t->status->label(),
            'assignees' => $this->assignees($t),
            'created' => $t->created_at->format('Y-m-d'),
            'resolved' => (string) $t->resolved_at?->format('Y-m-d'),
            'description' => RichText::plainText($t->description),
            'closure_reason' => (string) $t->closure_reason,
        ];
    }

    /** @return list<string|null> one cell per column of CSV_HEADERS; priority and status stay as their stored codes, as before */
    public function csv(Ticket $t): array
    {
        return [
            $t->reference, $t->title, $t->team->name, $this->companyLabel($t), $this->kindLabel($t), $this->clusterLabel($t),
            $t->category->label(), $t->priority->value, $t->status->value,
            $this->assignees($t), $t->created_at->format('Y-m-d'), $t->resolved_at?->format('Y-m-d'),
        ];
    }

    /** The kind of ticket, named in both languages: a company ticket or a general one (phase 7). */
    private function kindLabel(Ticket $ticket): string
    {
        return __('reports.kind.'.($ticket->company_id === null ? 'general' : 'company'));
    }

    /** The recurrence cluster the ticket is an occurrence of, or the named "no cluster" cell (phase 7). */
    private function clusterLabel(Ticket $ticket): string
    {
        return $ticket->cluster === null ? __('reports.by_cluster.none') : $ticket->cluster->title;
    }

    private function companyLabel(Ticket $ticket): string
    {
        return $ticket->company === null
            ? __('company.general')
            : $ticket->company->name.' (#'.$ticket->company->id.')';
    }

    private function assignees(Ticket $t): string
    {
        return $t->assignees->pluck('name')->implode('; ');
    }
}
