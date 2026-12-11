@props(['label', 'value', 'icon' => 'activity', 'delta' => null, 'lowerIsBetter' => false, 'hint' => null, 'tone' => 'default', 'size' => 'text-3xl'])
@php
    $bg = ['default' => 'bg-white', 'danger' => 'bg-red-50', 'warn' => 'bg-amber-50', 'good' => 'bg-brand-50'][$tone] ?? 'bg-white';
    $down = $delta && preg_match('/^[-−]/u', $delta);
    $good = $lowerIsBetter ? $down : ! $down;
@endphp
<div class="rounded-2xl border border-gray-200 p-4 min-w-0 {{ $bg }}">
    <div class="flex items-start gap-3">
        <i data-lucide="{{ $icon }}" class="w-7 h-7 text-brand-900 shrink-0"></i>
        <div class="flex-1 min-w-0">
            <div class="text-sm text-gray-600">{{ $label }}</div>
            <div class="flex flex-wrap items-center gap-x-2">
                <span class="{{ $size }} font-bold text-brand-900">{{ $value }}</span>
                @if ($delta)<span class="text-xs font-semibold rounded px-1.5 py-0.5 {{ $good ? 'bg-lime-soft text-brand-900' : 'bg-red-100 text-red-600' }}">{{ $down ? '▼' : '▲' }} {{ $delta }}</span>@endif
            </div>
            @if ($hint)<div class="text-xs text-gray-500">{{ $hint }}</div>@endif
            {{ $slot }}
        </div>
    </div>
</div>
