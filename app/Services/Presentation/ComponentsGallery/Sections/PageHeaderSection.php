<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;

final class PageHeaderSection extends AbstractSection
{
    private const ACTIONS = '<a href="#" class="btn-outline">{t:action_export}</a><a href="#" class="btn-primary">{t:action_new}</a>';

    public function key(): string
    {
        return 'page-header';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-page-header title="{t:ph_title}" subtitle="{t:ph_subtitle}">
                <x-slot:badge><x-badge value="active" /></x-slot:badge>
                <x-slot:meta><p class="text-xs text-gray-500">{t:ph_meta}</p></x-slot:meta>
                <a href="#" class="btn-primary">{t:action_new}</a>
            </x-page-header>
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('page-header.title_only', '<x-page-header title="{t:ph_title}" />');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        return [
            $this->demo('page-header.subtitle', '<x-page-header title="{t:ph_title}" subtitle="{t:ph_subtitle}" />'),
            $this->demo('page-header.actions', '<x-page-header title="{t:ph_title}" subtitle="{t:ph_subtitle}">'.self::ACTIONS.'</x-page-header>'),
            $this->demo('page-header.badge_meta', '<x-page-header title="{t:ph_title}" subtitle="{t:ph_subtitle}"><x-slot:badge><x-badge value="active" /><x-badge value="high" :icon="true" /></x-slot:badge><x-slot:meta><p class="mt-2 text-xs text-gray-500">{t:ph_meta}</p></x-slot:meta>'.self::ACTIONS.'</x-page-header>'),
            $this->demo('page-header.long', '<div class="max-w-md"><x-page-header title="{t:ph_long_title}" subtitle="{t:ph_subtitle}">'.self::ACTIONS.'</x-page-header></div>'),
        ];
    }
}
