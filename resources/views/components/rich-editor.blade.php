@props(['name', 'value' => null, 'invalid' => false, 'rows' => 8, 'label' => null])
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
