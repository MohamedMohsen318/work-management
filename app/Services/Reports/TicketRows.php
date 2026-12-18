<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Ticket;
use App\Services\Content\RichText;

final class TicketRows
{
    public const COLUMNS = ['number', 'title', 'team', 'company', 'kind', 'cluster', 'category', 'priority', 'status', 'assignees', 'created', 'resolved', 'description', 'closure_reason'];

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

    private function kindLabel(Ticket $ticket): string
    {
        return __('reports.kind.'.($ticket->company_id === null ? 'general' : 'company'));
    }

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
