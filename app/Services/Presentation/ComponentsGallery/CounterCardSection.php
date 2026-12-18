<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery;

/**
 * The gallery side of a counter card (open tickets, task backlog). The tag is a class component that asks a service
 * for the viewer's numbers, so the demos render the card's own view with sample numbers instead of the tag.
 */
abstract class CounterCardSection extends AbstractSection
{
    /** The view the component renders, for example "components.tasks.backlog-card". */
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
