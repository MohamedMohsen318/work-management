<?php

declare(strict_types=1);

namespace App\Services\Reports\Exports;

use App\Services\Reports\ReportTooLarge;

/** The only place that knows how many rows an export may hold, and the only one that refuses a larger one. */
final class ExportLimits
{
    /** kind of report => format => most rows */
    private const LIMITS = [
        'tickets' => ['pdf' => 500, 'xlsx' => 2000],
        'achievement' => ['pdf' => 2000, 'xlsx' => 2000],
    ];

    public static function for(string $report, ExportFormat $format): int
    {
        return self::LIMITS[$report][$format->value]
            ?? throw new \InvalidArgumentException("No export limit is defined for {$report} as {$format->value}.");
    }

    /** @throws ReportTooLarge when $rows is more than the limit; exactly the limit is allowed */
    public static function ensureWithin(string $report, ExportFormat $format, int $rows): void
    {
        $limit = self::for($report, $format);

        if ($rows > $limit) {
            throw new ReportTooLarge($rows, $limit);
        }
    }
}
