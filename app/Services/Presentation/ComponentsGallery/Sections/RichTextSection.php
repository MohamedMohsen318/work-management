<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;

final class RichTextSection extends AbstractSection
{
    public function key(): string
    {
        return 'rich-text';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-rich-text :value="$ticket->description" class="text-sm" />
            <x-rich-text :value="$ticket->description" empty="{t:rt_empty}" />
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('rich-text.empty', '<x-rich-text :value="null" />');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        $html = __('components_gallery.data.rich_html');
        $arabic = __('components_gallery.data.rich_ar');
        $plain = __('components_gallery.data.rich_plain');
        $hostile = __('components_gallery.data.rich_hostile');

        return [
            $this->demo('rich-text.formatted', '<x-rich-text :value="$html" class="text-sm" />', ['html' => $html], ['input' => $html]),
            $this->demo('rich-text.arabic', '<x-rich-text :value="$html" class="text-sm" />', ['html' => $arabic], ['input' => $arabic]),
            $this->demo('rich-text.legacy_plain', '<x-rich-text :value="$text" class="text-sm" />', ['text' => $plain], ['input' => $plain]),
            $this->demo('rich-text.hostile', '<x-rich-text :value="$html" class="text-sm" />', ['html' => $hostile], ['input' => $hostile]),
            $this->demo('rich-text.custom_empty', '<x-rich-text :value="\'\'" empty="{t:rt_empty}" class="text-sm" />'),
        ];
    }
}
