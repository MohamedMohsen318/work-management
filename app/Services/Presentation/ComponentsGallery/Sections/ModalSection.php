<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;

final class ModalSection extends AbstractSection
{
    private const BUTTONS = '<div class="flex justify-end gap-2"><button type="button" class="btn-outline" @click="show = false">{t:cancel}</button><button type="button" class="btn-primary" @click="show = false">{t:save}</button></div>';

    public function key(): string
    {
        return 'modal';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <button type="button" class="btn-primary" @click="$dispatch('open-modal', 'edit-title')">{t:modal_open}</button>

            <x-modal name="edit-title" title="{t:modal_title}" max-width="max-w-lg" :open="$errors->any()">
                <form method="POST" action="{{ $url }}"> ... </form>
            </x-modal>
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('modal.empty', $this->opener('gallery-modal-empty').'<x-modal name="gallery-modal-empty" title="{t:modal_title}"></x-modal>');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        return [
            $this->demo('modal.form', $this->opener('gallery-modal-form').'<x-modal name="gallery-modal-form" title="{t:modal_title}">'.$this->form('demo_modal_title').'</x-modal>'),
            $this->demo('modal.wide', $this->opener('gallery-modal-wide').'<x-modal name="gallery-modal-wide" title="{t:modal_title}" max-width="max-w-3xl"><p class="text-sm text-gray-600 mb-3">{t:modal_text}</p>'.self::BUTTONS.'</x-modal>'),
            $this->demo('modal.error', $this->opener('gallery-modal-error').'<x-modal name="gallery-modal-error" title="{t:modal_title}">'.$this->form('demo_modal_bad').'</x-modal>', [], ['errors' => ['demo_modal_bad' => __('components_gallery.sample.error_title')]]),
            $this->demo('modal.long', $this->opener('gallery-modal-long').'<x-modal name="gallery-modal-long" title="{t:modal_title}">@foreach (range(1, 12) as $i)<p class="text-sm text-gray-600 mb-3">{t:modal_text}</p>@endforeach'.self::BUTTONS.'</x-modal>'),
            $this->demo('modal.reopen', '<a href="{{ $reopenUrl }}" class="btn-outline inline-flex">{t:modal_reopen}</a><x-modal name="gallery-modal-reopen" title="{t:modal_title}" :open="$reopen">'.$this->form('demo_modal_reopen').'</x-modal>', ['reopen' => $context->reopen, 'reopenUrl' => $context->reopenUrl]),
        ];
    }

    private function opener(string $name): string
    {
        return '<button type="button" class="btn-primary" @click="$dispatch(\'open-modal\', \''.$name.'\')">{t:modal_open}</button>';
    }

    private function form(string $field): string
    {
        return '<form class="space-y-3" onsubmit="return false"><x-field name="'.$field.'" label="{t:field_title}" :required="true"><input id="'.$field.'" name="'.$field.'" class="input"></x-field>'.self::BUTTONS.'</form>';
    }
}
