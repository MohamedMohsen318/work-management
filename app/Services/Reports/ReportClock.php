<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Carbon\CarbonImmutable;

/** "Now" for the reports: the system clock (which Laravel's travelTo() also moves), or one fixed moment in a test. */
final class ReportClock
{
    private ?CarbonImmutable $fixed = null;

    public static function at(CarbonImmutable $moment): self
    {
        $clock = new self();
        $clock->fixed = $moment;

        return $clock;
    }

    public function now(): CarbonImmutable
    {
        return $this->fixed ?? CarbonImmutable::now();
    }
}
