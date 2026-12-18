<?php

declare(strict_types=1);

namespace App\Services\Reports;

final readonly class AchievementFigures
{
    public function __construct(
        public int $ticketsDone,
        public int $tasksDone,
        public ?float $onTimeRate,
        public ?float $averageHours,
        public int $reopened,
        public int $openNow,
        public int $overdueNow,
        public int $previousDone,
    ) {}
}
