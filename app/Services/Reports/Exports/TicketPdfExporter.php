<?php

declare(strict_types=1);

namespace App\Services\Reports\Exports;

use App\Models\Ticket;
use App\Services\Reports\TicketRows;
use Illuminate\Database\Eloquent\Builder;
use Mpdf\HTMLParserMode;
use Mpdf\Output\Destination;

/** The tickets as a PDF: one block per ticket, because a long description in a table cell makes mPDF shrink the text. */
final class TicketPdfExporter implements ReportExporter
{
    public function report(): string
    {
        return 'tickets';
    }

    public function format(): ExportFormat
    {
        return ExportFormat::Pdf;
    }

    public function write(ExportSubject $subject, string $path): void
    {
        if (! $subject instanceof TicketExportSubject) {
            throw new \InvalidArgumentException('The ticket PDF exports tickets.');
        }

        $mpdf = MpdfFactory::make(landscape: true);
        $mpdf->WriteHTML(
            "body { font-family: 'xbriyaz'; font-size: 11pt; } h3 { margin-bottom: 4px; } .meta { font-size: 10pt; color: #444; }",
            HTMLParserMode::HEADER_CSS,
        );

        foreach ($this->chunks($subject->query) as $html) {
            $mpdf->WriteHTML($html, HTMLParserMode::HTML_BODY);
        }

        file_put_contents($path, $mpdf->Output('', Destination::STRING_RETURN));
    }

    /**
     * The HTML of the document in the order it is written: the heading, one block per ticket (read lazily, so a large
     * export does not sit in memory) or the empty notice.
     *
     * @param  Builder<Ticket>  $query
     * @return \Generator<int, string>
     */
    public function chunks(Builder $query): \Generator
    {
        $rows = new TicketRows();
        $labels = $rows->labels();
        $empty = true;

        yield '<h2>'.e(__('report_export.heading')).'</h2>';

        foreach ($query->lazy(100) as $ticket) {
            $empty = false;

            yield view('reports.export-ticket', ['labels' => $labels, 'values' => $rows->display($ticket)])->render();
        }

        if ($empty) {
            yield '<p>'.e(__('report_export.empty')).'</p>';
        }
    }
}
