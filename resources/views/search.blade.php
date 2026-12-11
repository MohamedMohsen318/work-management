@extends('layouts.app')
@section('title', __('search.title'))
@section('crumb', __('search.title'))
@section('content')
<x-page-header :title="__('search.title')" :subtitle="__('search.subtitle')" />

<form method="GET" action="{{ route('search') }}" class="flex flex-wrap items-start gap-2" novalidate>
    <div class="relative flex-1 min-w-[220px]">
        <i data-lucide="search" class="w-4 h-4 absolute start-3 top-3 text-gray-400"></i>
        <input name="q" value="{{ $term !== '' ? $term : old('q') }}" class="input ps-9 @error('q') input-error @enderror" placeholder="{{ __('ui.app.search') }}" autofocus>
        @error('q')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <button class="btn-primary">{{ __('ui.common.search') }}</button>
</form>

@if ($results === null)
    <section class="card"><x-empty-state :text="__('search.prompt', ['min' => \App\Services\SearchService::MIN_LENGTH])" /></section>
@else
    <p class="text-sm text-gray-600" data-search-total="{{ $results['total'] }}">{{ trans_choice('search.found', $results['total'], ['count' => $results['total'], 'term' => $term]) }}</p>

    <section class="card" data-group="tickets">
        <h2 class="card-title">{{ __('ui.nav.tickets') }} ({{ $results['tickets']['total'] }})</h2>
        <ul class="divide-y text-sm">
            @forelse ($results['tickets']['items'] as $ticket)
                <li class="py-2 flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0"><a class="link" href="{{ route('tickets.show', $ticket) }}">{{ $ticket->reference }}</a> <span class="ms-1">{{ $ticket->title }}</span><div class="text-xs text-gray-500">{{ $ticket->team->name }}</div></div>
                    <div class="flex items-center gap-2"><x-badge :value="$ticket->status" /><x-badge :value="$ticket->priority" icon /></div>
                </li>
            @empty
                <li><x-empty-state :text="__('search.none')" /></li>
            @endforelse
        </ul>
        @if ($results['tickets']['total'] > $results['tickets']['items']->count())<a class="link text-sm mt-2 inline-block" href="{{ route('tickets.index', ['q' => $term]) }}">{{ __('search.see_all') }} ›</a>@endif    </section>

    <section class="card" data-group="tasks">
        <h2 class="card-title">{{ __('ui.nav.tasks') }} ({{ $results['tasks']['total'] }})</h2>
        <ul class="divide-y text-sm">
            @forelse ($results['tasks']['items'] as $task)
                <li class="py-2 flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0"><a class="link" href="{{ route('tasks.show', $task) }}">{{ $task->reference }}</a> <span class="ms-1">{{ $task->title }}</span><div class="text-xs text-gray-500">{{ $task->team->name }}</div></div>
                    <div class="flex items-center gap-2"><x-badge :value="$task->status" /><x-badge :value="$task->priority" icon /></div>
                </li>
            @empty
                <li><x-empty-state :text="__('search.none')" /></li>
            @endforelse
        </ul>
        @if ($results['tasks']['total'] > $results['tasks']['items']->count())<a class="link text-sm mt-2 inline-block" href="{{ route('tasks.index', ['q' => $term]) }}">{{ __('search.see_all') }} ›</a>@endif
    </section>

    @if ($results['sprints'] !== null)
        <section class="card" data-group="sprints">
            <h2 class="card-title">{{ __('ui.nav.sprints') }} ({{ $results['sprints']['total'] }})</h2>
            <ul class="divide-y text-sm">
                @forelse ($results['sprints']['items'] as $sprint)
                    <li class="py-2 flex flex-wrap items-center justify-between gap-2">
                        <div class="min-w-0"><a class="link" href="{{ route('sprints.show', $sprint) }}">{{ $sprint->name }}</a><div class="text-xs text-gray-500">{{ $sprint->team->name }} · {{ $sprint->start_date->translatedFormat('M j') }} – {{ $sprint->end_date->translatedFormat('M j, Y') }}</div></div>
                        <div class="flex items-center gap-2"><x-badge :value="$sprint->status" /></div>
                    </li>
                @empty
                    <li><x-empty-state :text="__('search.none')" /></li>
                @endforelse
            </ul>
            @if ($results['sprints']['total'] > $results['sprints']['items']->count())<a class="link text-sm mt-2 inline-block" href="{{ route('sprints.index', ['q' => $term]) }}">{{ __('search.see_all') }} ›</a>@endif
        </section>
    @endif

    @if ($results['users'] !== null)
        <section class="card" data-group="users">
            <h2 class="card-title">{{ __('ui.nav.users') }} ({{ $results['users']['total'] }})</h2>
            <ul class="divide-y text-sm">
                @forelse ($results['users']['items'] as $found)
                    <li class="py-2 flex flex-wrap items-center justify-between gap-2">
                        <div class="min-w-0"><x-user-chip :user="$found" /><div class="text-xs text-gray-500" dir="ltr">{{ $found->email }}</div></div>
                        <div class="flex items-center gap-2"><x-badge :value="$found->role" /><span class="text-xs text-gray-500">{{ $found->team?->name }}</span></div>
                    </li>
                @empty
                    <li><x-empty-state :text="__('search.none')" /></li>
                @endforelse
            </ul>
            @if ($results['users']['total'] > $results['users']['items']->count())<a class="link text-sm mt-2 inline-block" href="{{ route('users.index', ['q' => $term]) }}">{{ __('search.see_all') }} ›</a>@endif
        </section>
    @endif
@endif
@endsection