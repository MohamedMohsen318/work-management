@props(['label', 'value', 'icon' => 'activity', 'delta' => null, 'deltaLabel' => null, 'lowerIsBetter' => false, 'hint' => null, 'tone' => 'default', 'size' => 'text-3xl', 'href' => null])
@php
    $bg = ['default' => 'bg-white', 'danger' => 'bg-red-50', 'warn' => 'bg-amber-50', 'good' => 'bg-brand-50'][$tone] ?? 'bg-white';
    $change = $delta === null || $delta === '' ? null : (string) $delta;
    if ((is_int($delta) || is_float($delta)) && $delta > 0) {
        $change = '+'.$change;
    }
    $flat = $change !== null && preg_match('/^[+\-−]?0+(\.0+)?\s*%?$/u', $change) === 1;
    $down = $change !== null && preg_match('/^[-−]/u', $change) === 1;
    $direction = $flat ? 'flat' : ($down ? 'down' : 'up');
    $good = $lowerIsBetter ? $down : ! $down;
    $chip = $flat ? 'bg-gray-100 text-gray-600' : ($good ? 'bg-lime-soft text-brand-900' : 'bg-red-100 text-red-600');
    $arrow = ['flat' => '', 'down' => '▼ ', 'up' => '▲ '][$direction];
@endphp
@if ($href)<a href="{{ $href }}" class="block hover:opacity-90" aria-label="{{ $label }}">@endif
<div class="rounded-2xl border border-gray-200 p-4 min-w-0 {{ $bg }}">
    <div class="flex items-start gap-3">
        <i data-lucide="{{ $icon }}" class="w-7 h-7 text-brand-900 shrink-0"></i>
        <div class="flex-1 min-w-0">
            <div class="text-sm text-gray-600">{{ $label }}</div>
            <div class="flex flex-wrap items-center gap-x-2">
                <span class="{{ $size }} font-bold text-brand-900">{{ $value }}</span>
                @if ($change !== null)<span data-delta="{{ $direction }}" class="text-xs font-semibold rounded px-1.5 py-0.5 {{ $chip }}">{{ $arrow.$change }}{{ $deltaLabel ? ' '.$deltaLabel : '' }}</span>@endif
            </div>
            @if ($hint)<div class="text-xs text-gray-500">{{ $hint }}</div>@endif
            {{ $slot }}
        </div>
    </div>
</div>
@if ($href)</a>@endif
