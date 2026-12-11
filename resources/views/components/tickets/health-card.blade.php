@php
    $rows = [
        'on_time' => ['bg-green-600', __('ticket_insights.health.on_time')],
        'soon' => ['bg-amber-500', __('ticket_insights.health.soon').' ('.__('ticket_insights.health.soon_hint', ['days' => $soonDays]).')'],
        'overdue' => ['bg-red-600', __('ticket_insights.health.overdue')],
        'no_deadline' => ['bg-gray-400', __('ticket_insights.health.no_deadline')],
    ];
    $atRisk = $health['level'] === 'at_risk';
@endphp
<section class="card space-y-3" data-health-level="{{ $health['level'] }}">
    <div class="flex items-center justify-between gap-2">
        <h2 class="font-semibold text-brand-900">{{ __('ticket_insights.health.title') }}</h2>
        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $atRisk ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700' }}">{{ __('ticket_insights.health.level.'.$health['level']) }}</span>
    </div>
    <ul class="space-y-2">
        @foreach ($rows as $key => [$color, $label])
            @php($pct = $health['total'] > 0 ? (int) round($health[$key] / $health['total'] * 100) : 0)
            <li data-health-row="{{ $key }}">
                <div class="flex items-center justify-between text-sm"><span>{{ $label }}</span><b>{{ $health[$key] }}</b></div>
                <div class="h-1.5 rounded-full bg-gray-100"><div class="h-1.5 rounded-full {{ $color }}" style="width: {{ $pct }}%"></div></div>
            </li>
        @endforeach
    </ul>
    <p class="text-xs text-gray-500">{{ __('ticket_insights.health.rule', ['percent' => $riskPercent, 'now' => $health['overdue_percent']]) }}</p>
    @if ($health['long_stalled'] > 0)
        <p class="text-xs text-red-700">{{ __('ticket_insights.health.stalled', ['count' => $health['long_stalled'], 'days' => $stalledDays]) }}</p>
    @endif
</section>
