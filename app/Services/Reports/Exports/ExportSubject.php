<?php

declare(strict_types=1);

namespace App\Services\Reports\Exports;

interface ExportSubject
{
    public function report(): string;

    public function rowCount(): int;
}
