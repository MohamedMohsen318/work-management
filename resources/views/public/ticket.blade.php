@extends('layouts.public')
@section('title', $ticket['reference'])
@section('content')
<section class="card space-y-4" data-public-ticket>
    <div class="flex flex-wrap items-center gap-2">
        <span class="rounded-xl bg-lime-soft px-3 py-1 text-sm font-semibold">{{ $ticket['reference'] }}</span>
        <x-badge :value="$ticket['status']" />
        <x-badge :value="$ticket['priority']" />
    </div>

    <h1 class="text-2xl md:text-3xl font-bold text-brand-900" dir="auto">{{ $ticket['title'] }}</h1>

    <dl class="grid sm:grid-cols-2 gap-3 text-sm">
        <div><dt class="font-semibold text-gray-600">{{ __('share.public.created') }}</dt><dd>{{ $ticket['created_at']?->translatedFormat('M j, Y') }}</dd></div>
        <div><dt class="font-semibold text-gray-600">{{ __('share.public.updated') }}</dt><dd>{{ $ticket['updated_at']?->translatedFormat('M j, Y') }}</dd></div>
        @if ($ticket['due_date'])
            <div><dt class="font-semibold text-gray-600">{{ __('share.public.target_date') }}</dt><dd data-target-date>{{ $ticket['due_date']->translatedFormat('M j, Y') }}</dd></div>
        @endif
    </dl>
</section>

<section class="card">
    <h2 class="card-title">{{ __('share.public.description') }}</h2>
    <x-rich-text class="text-sm" :value="$ticket['description']" />
</section>

@if ($ticket['resolution'])
    <section class="card text-sm space-y-3" data-resolution>
        <h2 class="card-title">{{ __('share.public.resolution') }}</h2>

        @if ($ticket['resolution']['result'])
            <div class="flex items-center gap-3"><span class="w-28 font-semibold">{{ __('share.public.result') }}</span><x-badge :value="$ticket['resolution']['result']" /></div>
        @endif

        @if ($ticket['resolution']['summary'])
            <div class="flex gap-3"><span class="w-28 shrink-0 font-semibold">{{ __('share.public.summary') }}</span><p class="text-[13px] leading-relaxed whitespace-pre-line" dir="auto">{{ $ticket['resolution']['summary'] }}</p></div>
        @endif

        @if ($ticket['resolution']['resolved_at'])
            <div class="flex items-center gap-3"><span class="w-28 font-semibold">{{ __('share.public.resolved_on') }}</span><span>{{ $ticket['resolution']['resolved_at']->translatedFormat('M j, Y') }}</span></div>
        @endif
    </section>
@endif

@if ($ticket['expires_at'])
    <p class="text-center text-xs text-gray-500">{{ __('share.public.valid_until', ['date' => $ticket['expires_at']->translatedFormat('M j, Y')]) }}</p>
@endif
@endsection
