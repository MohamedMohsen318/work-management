@props(['users', 'max' => 3])
@php
    $palette = ['bg-lime-soft text-brand-900', 'bg-indigo-100 text-indigo-800', 'bg-amber-100 text-amber-800', 'bg-sky-100 text-sky-800', 'bg-pink-100 text-pink-800'];
    $list = collect($users)->values();
    $more = max(0, $list->count() - $max);
@endphp
<div class="flex -space-x-2 rtl:space-x-reverse">
    @foreach ($list->take($max) as $i => $u)
        <span title="{{ $u->name }}" class="w-7 h-7 rounded-full border-2 border-white grid place-items-center text-[10px] font-bold {{ $palette[$i % 5] }}">{{ $u->initials }}</span>
    @endforeach
    @if ($more > 0)<span class="w-7 h-7 rounded-full bg-gray-100 border-2 border-white grid place-items-center text-[10px] text-gray-600">+{{ $more }}</span>@endif
</div>
