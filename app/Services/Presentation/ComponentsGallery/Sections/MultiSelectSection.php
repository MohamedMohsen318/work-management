<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;
use App\Services\Presentation\ComponentsGallery\Samples;

final class MultiSelectSection extends AbstractSection
{
    public function key(): string
    {
        return 'multi-select';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-multi-select name="assignees" :options="$users->pluck('name', 'id')" :selected="old('assignees', [])" :invalid="$errors->has('assignees')" placeholder="{t:ms_placeholder}" />
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('multi-select.empty', '<x-multi-select name="demo_ms_empty" :options="[]" />');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        $vars = ['options' => Samples::userOptions()];

        return [
            $this->demo('multi-select.none', '<x-multi-select name="demo_ms_none" :options="$options" />', $vars),
            $this->demo('multi-select.selected', '<x-multi-select name="demo_ms_two" :options="$options" :selected="[1, 3]" />', $vars),
            $this->demo('multi-select.all', '<x-multi-select name="demo_ms_all" :options="$options" :selected="[1, 2, 3, 4, 5, 6]" />', $vars),
            $this->demo('multi-select.invalid', '<x-multi-select name="demo_ms_bad" :options="$options" :invalid="true" />', $vars),
            $this->demo('multi-select.placeholder', '<x-multi-select name="demo_ms_ph" :options="$options" placeholder="{t:ms_placeholder}" />', $vars),
        ];
    }
}
