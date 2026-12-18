<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;

final class EmptyStateSection extends AbstractSection
{
    public function key(): string
    {
        return 'empty-state';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-empty-state />
            <x-empty-state text="{t:es_custom}" />
            <x-empty-state :colspan="4" />
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('empty-state.default', '<x-empty-state />');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        $table = '<div class="tbl-wrap"><table class="tbl"><thead><tr><th>{t:th_name}</th><th>{t:th_status}</th></tr></thead><tbody>';
        $items = [__('components_gallery.sample.item_1'), __('components_gallery.sample.item_2'), __('components_gallery.sample.item_3')];

        return [
            $this->demo('empty-state.custom', '<x-empty-state text="{t:es_custom}" />'),
            $this->demo('empty-state.table', $table.'<x-empty-state :colspan="2" /></tbody></table></div>'),
            $this->demo('empty-state.list_with_data', '<ul class="divide-y">@forelse ($items as $item)<li class="py-2 text-sm">{{ $item }}</li>@empty<li><x-empty-state /></li>@endforelse</ul>', ['items' => $items]),
            $this->demo('empty-state.list_without_data', '<ul class="divide-y">@forelse ($items as $item)<li class="py-2 text-sm">{{ $item }}</li>@empty<li><x-empty-state text="{t:es_custom}" /></li>@endforelse</ul>', ['items' => []]),
        ];
    }
}
