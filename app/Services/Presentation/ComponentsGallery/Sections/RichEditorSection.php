<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;

final class RichEditorSection extends AbstractSection
{
    public function key(): string
    {
        return 'rich-editor';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-rich-editor name="description" :value="old('description', $ticket->description)" :invalid="$errors->has('description')" :rows="8" label="{t:rich_label}" />
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('rich-editor.empty', '<x-rich-editor name="demo_editor_empty" />');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        return [
            $this->demo('rich-editor.value', '<x-rich-editor name="demo_editor_value" :value="$html" />', ['html' => __('components_gallery.data.rich_html')]),
            $this->demo('rich-editor.arabic', '<x-rich-editor name="demo_editor_ar" :value="$html" />', ['html' => __('components_gallery.data.rich_ar')]),
            $this->demo('rich-editor.legacy_plain', '<x-rich-editor name="demo_editor_plain" :value="$text" />', ['text' => __('components_gallery.data.rich_plain')]),
            $this->demo('rich-editor.invalid', '<x-rich-editor name="demo_editor_invalid" :invalid="true" />'),
            $this->demo('rich-editor.rows_label', '<x-rich-editor name="demo_editor_rows" :rows="3" label="{t:rich_label}" />'),
        ];
    }
}
