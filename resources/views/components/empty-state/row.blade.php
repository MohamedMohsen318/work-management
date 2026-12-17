@props(['text' => null, 'colspan' => 1])
<tr data-empty-state="row"><td colspan="{{ $colspan }}" class="text-center text-gray-500 py-10">{{ $text ?? __('ui.common.no_results') }}</td></tr>
