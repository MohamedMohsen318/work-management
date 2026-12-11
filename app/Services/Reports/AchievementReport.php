<?php

namespace App\Services\Reports;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/** Data shared by the screen and both exports, so their numbers cannot differ. */
final readonly class AchievementReport
{
    public const MAX_ROWS = 2000;

    public const TIMEZONE = 'Africa/Cairo';

    /** @param list<AchievementItem> $items */
    public function __construct(
        public int $userId,
        public string $employeeName,
        public int $periodDays,
        public DateTimeImmutable $from,
        public DateTimeImmutable $generatedAt,
        public int $ticketsDone,
        public int $tasksDone,
        public ?float $onTimeRate,      // 0..1, null when no item has a due date
        public ?float $averageHours,    // null when nothing was completed
        public int $reopened,
        public int $openNow,
        public int $overdueNow,
        public int $previousDone,
        public array $items,
    ) {
        if (! in_array($periodDays, [7, 30], true)) {
            throw new InvalidArgumentException('Period must be 7 or 30 days.');
        }
    }

    public function fileName(string $extension): string
    {
        return sprintf(
            'achievement-%d-%dd-%s.%s',
            $this->userId,
            $this->periodDays,
            $this->local($this->generatedAt, 'Y-m-d'),
            $extension,
        );
    }

    public function local(DateTimeInterface $date, string $format = 'Y-m-d H:i'): string
    {
        return DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new DateTimeZone(self::TIMEZONE))
            ->format($format);
    }

    /** @return array<string, int|string> label => value */
    public function summary(): array
    {
        return [
            __('reports.tickets_done') => $this->ticketsDone,
            __('reports.tasks_done') => $this->tasksDone,
            __('reports.on_time_rate') => $this->onTimeRate === null ? '—' : round($this->onTimeRate * 100).'%',
            __('reports.average_hours') => $this->averageHours === null ? '—' : (string) round($this->averageHours, 1),
            __('reports.reopened') => $this->reopened,
            __('reports.open_now') => $this->openNow,
            __('reports.overdue_now') => $this->overdueNow,
            __('reports.previous_done') => $this->previousDone,
        ];
    }

    public function ensureExportable(): void
    {
        if (count($this->items) > self::MAX_ROWS) {
            throw new ReportTooLarge(count($this->items));
        }
    }
}
