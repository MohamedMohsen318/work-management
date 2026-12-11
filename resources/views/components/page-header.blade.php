@props(['title', 'subtitle' => null])
<div class="flex flex-wrap items-start justify-between gap-3">
    <div class="min-w-0">
        <h1 class="text-2xl md:text-3xl font-bold text-brand-900 flex flex-wrap items-center gap-3">{{ $title }} {{ $badge ?? '' }}</h1>
        @if ($subtitle)<p class="text-sm text-gray-500 mt-1">{{ $subtitle }}</p>@endif
        {{ $meta ?? '' }}
    </div>
    <div class="flex flex-wrap gap-2">{{ $slot }}</div>
</div>
