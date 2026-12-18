<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;

final class ProgressSection extends AbstractSection
{
    public function key(): string
    {
        return 'progress';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-progress :value="$task->progress" />
            <x-progress :value="60" :label="false" w="w-48" tone="bg-amber-500" />
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('progress.empty', '<x-progress />');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        return [
            $this->demo('progress.values', $this->rows(['<x-progress :value="0" />', '<x-progress :value="35" />', '<x-progress :value="100" />', '<x-progress :value="\App\Services\Reports\Percent::of(1, 3)" />'])),
            $this->demo('progress.tones', $this->rows(['<x-progress :value="70" w="w-48" />', '<x-progress :value="55" w="w-48" tone="bg-amber-500" />', '<x-progress :value="30" w="w-48" tone="bg-red-500" />', '<x-progress :value="45" w="w-48" tone="bg-blue-500" />'])),
            $this->demo('progress.no_label', $this->rows(['<x-progress :value="60" :label="false" w="w-48" />'])),
            $this->demo('progress.out_of_range', $this->rows(['<x-progress :value="150" />', '<x-progress :value="-10" />'])),
        ];
    }

    /** @param list<string> $items */
    private function rows(array $items): string
    {
        return '<div class="space-y-2">'.implode('', array_map(static fn (string $item): string => '<div>'.$item.'</div>', $items)).'</div>';
    }
}
