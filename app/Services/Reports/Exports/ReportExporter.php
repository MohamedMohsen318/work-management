<?php

declare(strict_types=1);

namespace App\Services\Reports\Exports;

/** Writes one kind of report in one format. The row limits are not its business: ExportLimits owns them. */
interface ReportExporter
{
    /** The kind of report this exporter writes (see ExportSubject::report()). */
    public function report(): string;

    public function format(): ExportFormat;

    /** Writes the finished file to $path. */
    public function write(ExportSubject $subject, string $path): void;
}
