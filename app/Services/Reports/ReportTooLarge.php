<?php

declare(strict_types=1);

namespace App\Services\Reports;

/** An export would hold more rows than its format allows (see Exports\ExportLimits). */
final class ReportTooLarge extends \RuntimeException
{
    public function __construct(public readonly int $rowCount, public readonly int $limit)
    {
        parent::__construct(__('report_export.too_large', ['count' => $rowCount, 'max' => $limit]));
    }
}
