<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Carbon\CarbonImmutable;

final class ReportClock
{
    private ?CarbonImmutable $fixed = null;

    public static function at(CarbonImmutable $moment): self
    {
        $clock = new self;
        $clock->fixed = $moment;

        return $clock;
    }

    public function now(): CarbonImmutable
    {
        return $this->fixed ?? CarbonImmutable::now();
    }
}
