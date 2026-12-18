<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery;

abstract class CounterCardSection extends AbstractSection
{
    abstract protected function view(): string;

    public function usage(): string
    {
        return '<x-'.$this->key().' />';
    }

    public function empty(): Demo
    {
        return $this->card('empty', Samples::emptyCounterStats());
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        return [
            $this->card('counts', Samples::counterStats()),
            $this->card('large_numbers', Samples::largeCounterStats()),
        ];
    }

    /** @param array{total:int,critical:int,unassigned:int,overdue:int,drafts:int} $stats */
    private function card(string $name, array $stats): Demo
    {
        return $this->demo(
            $this->key().'.'.$name,
            '<div class="max-w-xs">@include(\''.$this->view().'\', [\'stats\' => $stats])</div>',
            ['stats' => $stats],
        );
    }
}
