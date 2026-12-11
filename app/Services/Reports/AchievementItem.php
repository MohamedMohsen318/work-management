<?php

namespace App\Services\Reports;

use DateTimeImmutable;

final readonly class AchievementItem
{
    public function __construct(
        public string $number,
        public string $type,        // 'ticket' or 'task'
        public string $title,
        public string $priority,    // already translated by the caller
        public DateTimeImmutable $completedAt,
        public ?bool $onTime,       // null when there is no due date
    ) {}

    public function typeLabel(): string
    {
        return __('reports.type_'.$this->type);
    }

    public function timingLabel(): string
    {
        return match ($this->onTime) {
            true => __('reports.on_time'),
            false => __('reports.late'),
            null => '—',
        };
    }
}
