@props(['user' => null, 'size' => 'md', 'tone' => 'default'])
@php
    $sizes = ['xs' => 'w-6 h-6 text-[9px]', 'md' => 'w-8 h-8 text-xs', 'xl' => 'w-14 h-14 text-lg'];
    $palette = ['bg-lime-soft text-brand-900', 'bg-indigo-100 text-indigo-800', 'bg-amber-100 text-amber-800', 'bg-sky-100 text-sky-800', 'bg-pink-100 text-pink-800'];
    $colours = match ($tone) {
        'brand' => 'bg-brand-900 text-white',
        'auto' => $palette[(($user?->id ?: 1) - 1) % 5],
        default => $palette[0],
    };
@endphp
<span {{ $attributes->merge(['class' => 'rounded-full grid place-items-center font-bold shrink-0 '.($sizes[$size] ?? $sizes['md']).' '.$colours]) }}@if ($user) title="{{ $user->name }}"@endif>{{ $user?->initials }}</span>
