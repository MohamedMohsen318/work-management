<?php

declare(strict_types=1);

namespace App\Services\Reports\Exports;

use App\Models\Ticket;
use App\Services\Reports\CsvRow;
use App\Services\Reports\TicketRows;
use Illuminate\Database\Eloquent\Builder;

/** The CSV of the same rows: UTF-8 with a BOM so Excel opens Arabic correctly. */
final class TicketCsvExporter
{
    /** @param Builder<Ticket> $query */
    public function stream(Builder $query): void
    {
        $rows = new TicketRows();
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_values(TicketRows::CSV_HEADERS), ',', '"', '\\');

        $query->chunkById(200, function ($tickets) use ($out, $rows): void {
            foreach ($tickets as $ticket) {
                CsvRow::write($out, $rows->csv($ticket));
            }
        });

        fclose($out);
    }
}
