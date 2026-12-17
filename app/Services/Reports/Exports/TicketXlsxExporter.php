<?php

declare(strict_types=1);

namespace App\Services\Reports\Exports;

use App\Services\Reports\TicketRows;
use Illuminate\Support\Facades\App;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/** The tickets as an Excel sheet: the declared columns of TicketRows, as text cells only (a "=" value is never a formula). */
final class TicketXlsxExporter implements ReportExporter
{
    private const CELL_LIMIT = 32767;

    public function report(): string
    {
        return 'tickets';
    }

    public function format(): ExportFormat
    {
        return ExportFormat::Xlsx;
    }

    public function write(ExportSubject $subject, string $path): void
    {
        if (! $subject instanceof TicketExportSubject) {
            throw new \InvalidArgumentException('The ticket Excel file exports tickets.');
        }

        $rows = new TicketRows();
        $writer = new Writer();
        $writer->openToFile($path);

        try {
            $sheet = $writer->getCurrentSheet();
            $sheet->setName(__('report_export.sheet'));

            if (App::currentLocale() === 'ar') {
                $sheet->setSheetView((new SheetView())->setRightToLeft(true));
            }

            $writer->addRow($this->row($rows->labels()));

            foreach ($subject->query->lazy(200) as $ticket) {
                $writer->addRow($this->row($rows->display($ticket)));
            }
        } finally {
            $writer->close();
        }
    }

    /** @param array<string, string> $cells column => text; written in the order of TicketRows::COLUMNS */
    private function row(array $cells): Row
    {
        return new Row(array_map(
            fn (string $column): StringCell => new StringCell(mb_substr($cells[$column], 0, self::CELL_LIMIT), null),
            TicketRows::COLUMNS,
        ));
    }
}
