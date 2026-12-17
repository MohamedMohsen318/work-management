@props(['health', 'lang', 'soonDays', 'riskPercent', 'stalledDays'])
@php
    $rows = [
        'on_time' => ['bg-green-600', __($lang.'.on_time')],
        'soon' => ['bg-amber-500', __($lang.'.soon').' ('.__($lang.'.soon_hint', ['days' => $soonDays]).')'],
        'overdue' => ['bg-red-600', __($lang.'.overdue')],
        'no_deadline' => ['bg-gray-400', __($lang.'.no_deadline')],
    ];
@endphp
<section class="card space-y-3" data-health-level="{{ $health['level'] }}">
    <div class="flex items-center justify-between gap-2">
        <h2 class="font-semibold text-brand-900">{{ __($lang.'.title') }}</h2>
        <x-badge :value="$health['level']" :tone="$health['level'] === 'at_risk' ? 'danger' : 'success'" :label="__($lang.'.level.'.$health['level'])" />
    </div>
    <ul class="space-y-2">
        @foreach ($rows as $row => [$color, $text])
            <li data-health-row="{{ $row }}">
                <div class="flex items-center justify-between text-sm"><span>{{ $text }}</span><b>{{ $health[$row] }}</b></div>
                <x-progress :value="$health['total'] > 0 ? (int) round($health[$row] / $health['total'] * 100) : 0" :label="false" h="h-1.5" track="bg-gray-100" w="w-full" :tone="$color" />
            </li>
        @endforeach
    </ul>
    <p class="text-xs text-gray-500">{{ __($lang.'.rule', ['percent' => $riskPercent, 'now' => $health['overdue_percent']]) }}</p>
    @if ($health['long_stalled'] > 0)
        <p class="text-xs text-red-700">{{ __($lang.'.stalled', ['count' => $health['long_stalled'], 'days' => $stalledDays]) }}</p>
    @endif
</section>
