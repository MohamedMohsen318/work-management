<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Services\Reports\Exports\ExportSubject;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Data shared by the screen and both exports, so their numbers cannot differ. It holds raw values: the clock reading
 * is the end of the period, and every label is made at render time (AchievementPresenter).
 */
final readonly class AchievementReport implements ExportSubject
{
    public const TIMEZONE = 'Africa/Cairo';

    /** @param list<AchievementItem> $items */
    public function __construct(
        public AchievementScope $scope,
        public AchievementPeriod $period,
        public AchievementFigures $figures,
        public array $items,
    ) {}

    public function report(): string
    {
        return 'achievement';
    }

    public function rowCount(): int
    {
        return count($this->items);
    }

    public function fileName(string $extension): string
    {
        return sprintf(
            'achievement-%d-%dd-%s.%s',
            $this->scope->userId(),
            $this->period->days,
            $this->local($this->period->to, 'Y-m-d'),
            $extension,
        );
    }

    public function local(DateTimeInterface $date, string $format = 'Y-m-d H:i'): string
    {
        return DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new DateTimeZone(self::TIMEZONE))
            ->format($format);
    }

    /**
     * The totals under stable keys (the same as the lang keys in reports.php) with raw values: rates as 0..1 or null,
     * hours as a float or null.
     *
     * @return array{tickets_done: int, tasks_done: int, on_time_rate: ?float, average_hours: ?float, reopened: int, open_now: int, overdue_now: int, previous_done: int}
     */
    public function summary(): array
    {
        return [
            'tickets_done' => $this->figures->ticketsDone,
            'tasks_done' => $this->figures->tasksDone,
            'on_time_rate' => $this->figures->onTimeRate,
            'average_hours' => $this->figures->averageHours,
            'reopened' => $this->figures->reopened,
            'open_now' => $this->figures->openNow,
            'overdue_now' => $this->figures->overdueNow,
            'previous_done' => $this->figures->previousDone,
        ];
    }
}
