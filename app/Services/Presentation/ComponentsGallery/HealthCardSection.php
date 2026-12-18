<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery;

abstract class HealthCardSection extends AbstractSection
{
    abstract protected function view(): string;

    abstract protected function scope(): string;

    public function usage(): string
    {
        return '<x-'.$this->key().' />';
    }

    public function empty(): Demo
    {
        return $this->card('empty', Samples::emptyHealth());
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        return [
            $this->card('healthy', Samples::healthyHealth()),
            $this->card('at_risk', Samples::atRiskHealth()),
        ];
    }

    /** @param array{on_time:int,soon:int,overdue:int,no_deadline:int,total:int,overdue_percent:int,level:string,long_stalled:int} $health */
    private function card(string $name, array $health): Demo
    {
        return $this->demo(
            $this->key().'.'.$name,
            '<div class="max-w-md">@include(\''.$this->view().'\', [\'health\' => $health, \'soonDays\' => $soonDays, \'riskPercent\' => $riskPercent, \'stalledDays\' => $stalledDays])</div>',
            ['health' => $health, ...Samples::thresholds($this->scope())],
        );
    }
}
