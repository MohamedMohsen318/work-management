<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * The window of an achievement report: today and the days before it, in Cairo time. Its end is the moment the report
 * was made (the clock reading), so a report never needs a separate "generated at".
 */
final readonly class AchievementPeriod
{
    public const DAYS = [7, 30];

    private function __construct(public int $days, public CarbonImmutable $from, public CarbonImmutable $to) {}

    public static function lastDays(int $days, CarbonImmutable $now): self
    {
        if (! in_array($days, self::DAYS, true)) {
            throw new InvalidArgumentException('Period must be 7 or 30 days.');
        }

        $now = $now->setTimezone(AchievementReport::TIMEZONE);

        return new self($days, $now->startOfDay()->subDays($days - 1), $now);
    }

    /** @return array{CarbonImmutable, CarbonImmutable} both ends included, in the application time zone the columns use */
    public function stored(): array
    {
        return [$this->inAppZone($this->from), $this->inAppZone($this->to)];
    }

    /** @return array{CarbonImmutable, CarbonImmutable} the equally long window just before, shifted back by its length */
    public function previousStored(): array
    {
        return [$this->inAppZone($this->from->subDays($this->days)), $this->inAppZone($this->to->subDays($this->days))];
    }

    private function inAppZone(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->setTimezone((string) config('app.timezone'));
    }
}
