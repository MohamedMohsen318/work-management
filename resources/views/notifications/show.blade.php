@extends('layouts.app')
@section('title', __('ui.notifications.details'))
@section('crumb', __('ui.notifications.details'))
@php($crumbs = [__('ui.nav.notifications'), __('ui.notifications.details')])
@section('content')
<x-page-header :title="__('ui.notifications.details')" />
@if (! $visible)
    {{-- QA-01: the item this notification points at is outside the recipient's scope. Show nothing about it. --}}
    <section class="card text-sm">
        <x-empty-state :text="__('ui.notifications.item_gone')" />
        <div class="mt-4 flex gap-2">
            <a href="{{ route('notifications.index') }}" class="btn-outline">{{ __('ui.common.back') }}</a>
        </div>
    </section>
@else
<div class="flex flex-wrap items-center gap-3">
    <span class="inline-flex items-center gap-2 rounded-full bg-lime-soft px-4 py-2 text-sm font-semibold"><i data-lucide="{{ $notification->type->icon() }}" class="w-4 h-4"></i>{{ $notification->type->label() }}</span>
    <h2 class="text-2xl font-bold text-brand-900">{{ $notification->title }}</h2>
    <div class="ms-auto flex gap-2">
        <a href="{{ route('notifications.index') }}" class="btn-outline">{{ __('ui.common.back') }}</a>
        @if (! empty($notification->data['url']))<a href="{{ $notification->data['url'] }}" class="btn-primary"><i data-lucide="external-link" class="w-4 h-4"></i>{{ __('ui.notifications.open_item') }}</a>@endif
    </div>
</div>

<div class="grid lg:grid-cols-2 gap-4">
    <section class="card text-sm"><h2 class="card-title">{{ __('ui.notifications.message') }}</h2>
        <div class="rounded-xl bg-lime-soft/60 border border-lime p-3 flex gap-3 mb-3"><i data-lucide="bell" class="w-5 h-5 shrink-0"></i>{{ $notification->body }}</div>
        <dl class="divide-y border rounded-xl overflow-hidden">
            @foreach ([
                __('ui.notifications.event_type') => $notification->type->label(),
                __('ui.notifications.channel') => __('ui.notifications.in_app'),
                __('ui.notifications.created_at') => $notification->created_at->translatedFormat('M j, Y, H:i'),
                __('ui.notifications.read_at') => $notification->read_at?->translatedFormat('M j, Y, H:i') ?? __('ui.notifications.unread'),
                __('ui.common.reference') => $notification->reference() ?? '—',
            ] as $label => $value)
                <div class="grid grid-cols-5"><dt class="col-span-2 bg-gray-50 px-3 py-2 font-semibold">{{ $label }}</dt><dd class="col-span-3 px-3 py-2">{{ $value }}</dd></div>
            @endforeach
        </dl>
    </section>

    <section class="card text-sm"><h2 class="card-title">{{ __('ui.notifications.related') }}</h2>
        @if ($subject)
            @php($isTicket = $subject instanceof \App\Models\Ticket)
            <div class="flex items-center justify-between gap-2 rounded-xl border p-3 mb-3"><div class="flex items-center gap-3"><i data-lucide="{{ $isTicket ? 'ticket' : 'square-check' }}" class="w-7 h-7"></i><div><b class="text-base">{{ $subject->reference }}</b><div>{{ $subject->title }}</div></div></div><x-badge :value="$subject->status" /></div>
            <dl class="divide-y">
                <div class="flex items-center py-2.5"><dt class="w-36 font-semibold">{{ __('ui.common.priority') }}</dt><dd><x-badge :value="$subject->priority" icon /></dd></div>
                <div class="flex items-center py-2.5"><dt class="w-36 font-semibold">{{ __('ui.common.team') }}</dt><dd>{{ $subject->team->name }}</dd></div>
                <div class="flex items-center py-2.5"><dt class="w-36 font-semibold">{{ __('ui.common.assignees') }}</dt><dd class="flex flex-wrap gap-2">@foreach ($subject->assignees as $a)<x-user-chip :user="$a" />@endforeach</dd></div>
                <div class="flex items-center py-2.5"><dt class="w-36 font-semibold">{{ __('ui.common.due_date') }}</dt><dd>{{ $subject->due_date?->translatedFormat('M j, Y') ?? '—' }}</dd></div>
            </dl>
        @else
            <x-empty-state :text="__('ui.notifications.item_gone')" />
        @endif
    </section>
</div>

@if ($timeline->isNotEmpty())
    <section class="card"><h2 class="card-title">{{ __('ui.notifications.timeline') }}</h2><x-activity-feed :activities="$timeline" /></section>
@endif
@endif
@endsection