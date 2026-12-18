<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;

final class FieldSection extends AbstractSection
{
    public function key(): string
    {
        return 'field';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-field name="title" label="{t:field_title}" :required="true" hint="{t:field_hint}">
                <input id="title" name="title" class="input" value="{{ old('title') }}">
            </x-field>
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('field.empty', '<x-field name="demo_empty"><input id="demo_empty" name="demo_empty" class="input"></x-field>');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        return [
            $this->demo('field.basic', '<x-field name="demo_basic" label="{t:field_title}"><input id="demo_basic" name="demo_basic" class="input" value="{t:field_value}"></x-field>'),
            $this->demo('field.required_hint', '<x-field name="demo_required" label="{t:field_title}" :required="true" hint="{t:field_hint}"><input id="demo_required" name="demo_required" class="input"></x-field>'),
            $this->demo('field.error', '<x-field name="demo_email" label="{t:field_email}" :required="true"><input id="demo_email" name="demo_email" class="input input-error" value="{t:field_value}"></x-field>', [], ['errors' => ['demo_email' => __('components_gallery.sample.error_email')]]),
            $this->demo('field.error_over_hint', '<x-field name="demo_both" label="{t:field_email}" hint="{t:field_hint}"><input id="demo_both" name="demo_both" class="input input-error"></x-field>', [], ['errors' => ['demo_both' => __('components_gallery.sample.error_email')]]),
            $this->demo('field.controls', '<div class="grid gap-3 md:grid-cols-2"><x-field name="demo_notes" label="{t:field_notes}"><textarea id="demo_notes" name="demo_notes" rows="3" class="input"></textarea></x-field><x-field name="demo_select" label="{t:fs_priority}"><select id="demo_select" name="demo_select" class="input"><option>{t:fs_priority}</option></select></x-field></div>'),
        ];
    }
}
