@props(['value' => 0, 'label' => true, 'w' => 'w-24', 'tone' => 'bg-green-500', 'rawLabel' => false, 'h' => 'h-2', 'track' => 'bg-gray-200'])
@php
    $raw = is_numeric($value) ? (float) $value : 0.0;
    $clamped = min(100, max(0, $raw));
@endphp
<div class="flex items-center gap-2">
    <div class="{{ $h }} rounded-full {{ $track }} overflow-hidden {{ $w }}"><div role="progressbar" aria-valuenow="{{ $clamped }}" aria-valuemin="0" aria-valuemax="100" class="{{ $h }} rounded-full {{ $tone }}" style="width: {{ $clamped }}%"></div></div>
    @if ($label)<span dir="ltr" class="text-xs tabular-nums">{{ $rawLabel ? $raw : $clamped }}%</span>@endif
</div>
