@props(['users', 'max' => 3])
@php
    $list = collect($users)->values();
    $more = max(0, $list->count() - $max);
@endphp
<div class="flex -space-x-2 rtl:space-x-reverse">
    @foreach ($list->take($max) as $user)
        <x-avatar :user="$user" tone="auto" class="border-2 border-white" />
    @endforeach
    @if ($more > 0)<span dir="ltr" class="w-8 h-8 rounded-full bg-gray-100 border-2 border-white grid place-items-center text-xs text-gray-600">+{{ $more }}</span>@endif
</div>
