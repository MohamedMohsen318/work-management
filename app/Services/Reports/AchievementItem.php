<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Priority;
use DateTimeImmutable;

final readonly class AchievementItem
{
    public function __construct(
        public string $number,
        public string $type,
        public string $title,
        public Priority $priority,
        public DateTimeImmutable $completedAt,
        public ?bool $onTime,
    ) {}
}
