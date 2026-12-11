@props(['name', 'value' => null, 'invalid' => false, 'rows' => 8, 'label' => null])
@php
    // The textarea carries the stored HTML. Without JavaScript it simply stays a textarea; with it, TipTap takes over.
    $html = \App\Support\RichText::render(is_string($value) ? $value : null);
    $buttons = [
        ['bold', 'B', 'editor.bold'], ['italic', 'I', 'editor.italic'], ['underline', 'U', 'editor.underline'], ['strike', 'S', 'editor.strike'], '|',
        ['h2', 'H2', 'editor.heading2'], ['h3', 'H3', 'editor.heading3'], '|',
        ['bulletList', '•', 'editor.bullet_list'], ['orderedList', '1.', 'editor.numbered_list'], ['blockquote', '❝', 'editor.quote'], '|',
        ['code', '</>', 'editor.code'], ['codeBlock', '{ }', 'editor.code_block'], '|',
        ['link', '🔗', 'editor.link'], ['unlink', '⛓', 'editor.unlink'], '|',
        ['undo', '↶', 'editor.undo'], ['redo', '↷', 'editor.redo'],
    ];
@endphp
<x-rich-styles />
<div data-rich-editor data-label="{{ $label ?? __('ui.common.description') }}" data-link-prompt="{{ __('editor.link_prompt') }}" data-link-invalid="{{ __('editor.link_invalid') }}" @class(['rich-editor', 'rich-editor--error' => $invalid])>
    <div class="rich-toolbar" role="toolbar" aria-label="{{ __('editor.toolbar') }}" data-toolbar hidden>
        @foreach ($buttons as $button)
            @if ($button === '|')
                <span class="rich-sep" aria-hidden="true"></span>
            @else
                <button type="button" data-cmd="{{ $button[0] }}" title="{{ __($button[2]) }}" aria-label="{{ __($button[2]) }}">{{ $button[1] }}</button>
            @endif
        @endforeach
    </div>
    <div data-editor hidden></div>
    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}" class="input" data-field>{{ $html }}</textarea>
</div>
