<?php

declare(strict_types=1);

namespace App\Services\Reports;

final class ReportTooLarge extends \RuntimeException
{
    public function __construct(public readonly int $rowCount, public readonly int $limit)
    {
        parent::__construct(__('report_export.too_large', ['count' => $rowCount, 'max' => $limit]));
    }
}
