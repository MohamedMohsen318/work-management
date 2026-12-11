@props(['user'])
@if ($user)
    <span class="inline-flex items-center gap-2"><span class="w-6 h-6 rounded-full bg-lime-soft text-brand-900 text-[9px] font-bold grid place-items-center">{{ $user->initials }}</span>{{ $user->name }}</span>
@else
    <span class="text-gray-400">—</span>
@endif
