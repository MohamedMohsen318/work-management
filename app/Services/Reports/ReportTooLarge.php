<?php

namespace App\Services\Reports;

use RuntimeException;

final class ReportTooLarge extends RuntimeException
{
    public function __construct(public readonly int $rowCount)
    {
        parent::__construct(__('reports.too_large', ['max' => AchievementReport::MAX_ROWS]));
    }
}
