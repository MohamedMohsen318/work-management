<?php

declare(strict_types=1);

namespace App\Services\Reports\Exports;

/** What is being exported: a kind of report and the number of rows its file would hold. */
interface ExportSubject
{
    /** The kind of report, also the value of the "report" column of the audit row: "tickets" or "achievement". */
    public function report(): string;

    /** Counted by the same query or list the file is written from, so the limit and the audit row match the file. */
    public function rowCount(): int;
}
