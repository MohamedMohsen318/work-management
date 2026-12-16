<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Priority;
use DateTimeImmutable;

/** One completed ticket or task. Raw values only: the labels are made by AchievementPresenter when it is drawn. */
final readonly class AchievementItem
{
    public function __construct(
        public string $number,
        public string $type,        // 'ticket' or 'task'
        public string $title,
        public Priority $priority,
        public DateTimeImmutable $completedAt,
        public ?bool $onTime,       // null when there is no due date
    ) {}
}
