@props(['text' => null, 'colspan' => null])
@if ($colspan)
    <tr><td colspan="{{ $colspan }}" class="text-center text-gray-500 py-10">{{ $text ?? __('ui.common.no_results') }}</td></tr>
@else
    <div class="text-center text-gray-500 py-10">{{ $text ?? __('ui.common.no_results') }}</div>
@endif
