@props(['value' => 0, 'label' => true, 'w' => 'w-24', 'tone' => 'bg-green-500'])
<div class="flex items-center gap-2">
    <div class="h-2 rounded-full bg-gray-200 overflow-hidden {{ $w }}"><div class="h-2 rounded-full {{ $tone }}" style="width: {{ min(100, max(0, $value)) }}%"></div></div>
    @if ($label)<span class="text-xs tabular-nums">{{ $value }}%</span>@endif
</div>
