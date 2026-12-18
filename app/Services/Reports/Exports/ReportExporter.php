<?php

declare(strict_types=1);

namespace App\Services\Reports\Exports;

interface ReportExporter
{
    public function report(): string;

    public function format(): ExportFormat;

    public function write(ExportSubject $subject, string $path): void;
}
