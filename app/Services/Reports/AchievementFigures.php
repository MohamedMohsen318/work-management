<?php

declare(strict_types=1);

namespace App\Services\Reports;

/** The totals of an achievement report, as raw numbers. */
final readonly class AchievementFigures
{
    public function __construct(
        public int $ticketsDone,
        public int $tasksDone,
        public ?float $onTimeRate,      // 0..1, null when no item has a due date
        public ?float $averageHours,    // null when nothing was completed
        public int $reopened,
        public int $openNow,
        public int $overdueNow,
        public int $previousDone,
    ) {}
}
