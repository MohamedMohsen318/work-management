@props(['text' => null, 'colspan' => null])
@if ($colspan)
    <x-empty-state.row :colspan="$colspan" :text="$text" />
@else
    <div data-empty-state="block" class="text-center text-gray-500 py-10">{{ $text ?? __('ui.common.no_results') }}</div>
@endif
