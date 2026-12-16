<?php

declare(strict_types=1);

namespace App\Services\Reports\Exports;

/** The file formats a report can be exported to. */
enum ExportFormat: string
{
    case Pdf = 'pdf';
    case Xlsx = 'xlsx';

    public function mimeType(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::Xlsx => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        };
    }
}
