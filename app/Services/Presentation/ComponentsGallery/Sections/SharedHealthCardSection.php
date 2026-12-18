<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;
use App\Services\Presentation\ComponentsGallery\Samples;

final class SharedHealthCardSection extends AbstractSection
{
    private const CODE = '<div class="max-w-md"><x-health-card :health="$health" lang="ticket_insights.health" :soon-days="$soonDays" :risk-percent="$riskPercent" :stalled-days="$stalledDays" /></div>';

    public function key(): string
    {
        return 'health-card';
    }

    public function usage(): string
    {
        return '<x-health-card :health="$health" lang="ticket_insights.health" :soon-days="3" :risk-percent="20" :stalled-days="7" />';
    }

    public function empty(): Demo
    {
        return $this->demo('health-card.empty', self::CODE, ['health' => Samples::emptyHealth(), ...Samples::thresholds('tickets')]);
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        return [
            $this->demo('health-card.healthy', self::CODE, ['health' => Samples::healthyHealth(), ...Samples::thresholds('tickets')]),
            $this->demo('health-card.at_risk', self::CODE, ['health' => Samples::atRiskHealth(), ...Samples::thresholds('tickets')]),
        ];
    }
}
