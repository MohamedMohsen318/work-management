@extends('layouts.app')
@section('title', __('ui.nav.overview'))
@section('crumb', __('ui.nav.overview'))
@section('content')
@php($stats = $summary['stats'])
<div class="flex flex-wrap items-start justify-between gap-3">
    <div><h1 class="text-2xl md:text-3xl font-bold text-brand-900">{{ __('ui.overview.title') }}</h1><p class="text-sm text-gray-500 mt-1">{{ __('ui.overview.subtitle') }}</p></div>
    <div class="flex flex-wrap items-center gap-2 text-sm"><span class="font-semibold">{{ __('ui.overview.role_scope') }}:</span>
        <a href="{{ route('overview') }}" class="rounded-full px-3 py-1 text-xs {{ $scope === null ? 'bg-lime font-semibold text-brand-900' : 'bg-gray-100 text-gray-700' }}">{{ __('ui.overview.all_roles') }}</a>
        @foreach (\App\Enums\UserRole::cases() as $role)
            <a href="{{ route('overview', ['role' => $role->value]) }}" class="rounded-full px-3 py-1 text-xs {{ $scope === $role ? 'bg-lime font-semibold text-brand-900' : 'bg-gray-100 text-gray-700' }}">{{ $role->label() }}</a>
        @endforeach
    </div>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <x-stat-card :label="__('ui.overview.open_tickets')" :value="$stats['open_tickets']['value']" :delta="$stats['open_tickets']['delta']" lower-is-better icon="ticket" :hint="__('ui.overview.vs_7_days')" />
    <x-stat-card :label="__('ui.overview.open_tasks')" :value="$stats['open_tasks']['value']" :delta="$stats['open_tasks']['delta']" lower-is-better icon="square-check" :hint="__('ui.overview.vs_7_days')" />
    <x-stat-card :label="__('ui.overview.sprint_progress')" :value="($summary['sprint']['overview']['stats']['percent'] ?? 0).'%'" icon="zap">
        <div class="mt-2"><x-progress :value="$summary['sprint']['overview']['stats']['percent'] ?? 0" :label="false" w="w-full" tone="bg-lime" /></div>
    </x-stat-card>
    <x-stat-card :label="__('ui.overview.overdue')" :value="$stats['overdue']['value']" :delta="$stats['overdue']['delta']" lower-is-better icon="alert-triangle" :hint="__('ui.overview.vs_7_days')" />
</div>

@include('overview._mine', ['mine' => $mine, 'statusCards' => $statusCards])

<div class="grid xl:grid-cols-3 gap-4">
    @if ($summary['internal'])
    <section class="card xl:col-span-2">
        <h2 class="text-lg font-bold text-brand-900 flex items-center gap-2 mb-3"><i data-lucide="users" class="w-5 h-5"></i>{{ __('ui.overview.team_workload') }}</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @forelse ($summary['workload'] as $member)
                <div class="border border-gray-200 rounded-xl p-3 text-sm">
                    <div class="flex items-center gap-2 mb-2"><span class="w-9 h-9 rounded-full bg-lime-soft text-brand-900 grid place-items-center text-xs font-bold">{{ $member->initials }}</span><div class="min-w-0"><div class="font-semibold leading-tight truncate">{{ $member->name }}</div><div class="text-xs text-gray-500 truncate">{{ $member->team?->name }}</div></div></div>
                    <div class="space-y-1">
                        <div class="flex justify-between"><span class="flex items-center gap-1.5"><i data-lucide="ticket" class="w-3.5 h-3.5"></i>{{ __('ui.overview.assigned_tickets') }}</span><b>{{ $member->tickets_count }}</b></div>
                        <div class="flex justify-between"><span class="flex items-center gap-1.5"><i data-lucide="square-check" class="w-3.5 h-3.5"></i>{{ __('ui.overview.assigned_tasks') }}</span><b>{{ $member->tasks_count }}</b></div>
                        <div class="flex justify-between"><span class="flex items-center gap-1.5"><i data-lucide="star" class="w-3.5 h-3.5"></i>{{ __('ui.overview.followed_tickets') }}</span><b>{{ $member->followed_count }}</b></div>
                    </div>
                </div>
            @empty
                <div class="sm:col-span-4"><x-empty-state /></div>
            @endforelse
        </div>
    </section>
    @endif

    <section class="card">
        <h2 class="text-lg font-bold text-brand-900 flex items-center gap-2 mb-3"><i data-lucide="flag" class="w-5 h-5"></i>{{ __('ui.overview.current_sprint') }}</h2>
        @if ($summary['sprint'])
            @php($sprint = $summary['sprint']['model'])
            @php($o = $summary['sprint']['overview']['stats'])
            <div class="flex items-center justify-between gap-2"><a class="font-bold link" href="{{ route('sprints.show', $sprint) }}">{{ $sprint->name }}</a><x-badge :value="$sprint->status" /></div>
            <div class="grid grid-cols-2 gap-4 mt-3 text-sm">
                <dl class="space-y-1.5">
                    <div class="flex items-center justify-between gap-2"><dt class="text-gray-600">{{ __('ui.overview.period') }}</dt><dd class="font-medium text-end">{{ $sprint->start_date->translatedFormat('M j') }} – {{ $sprint->end_date->translatedFormat('M j, Y') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-600">{{ __('ui.overview.total_items') }}</dt><dd class="font-medium">{{ $o['total'] }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-600">{{ __('ui.sprints.completed') }}</dt><dd class="font-medium">{{ $o['completed'] }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-600">{{ __('ui.sprints.in_progress') }}</dt><dd class="font-medium">{{ $o['in_progress'] }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-600">{{ __('ui.overview.not_started') }}</dt><dd class="font-medium">{{ $o['not_started'] }}</dd></div>
                </dl>
                <div class="border-s ps-4"><div class="text-gray-600">{{ __('ui.sprints.progress') }}</div><div class="text-3xl font-bold text-brand-900">{{ $o['percent'] }}%</div><x-progress :value="$o['percent']" :label="false" w="w-full" tone="bg-lime" /></div>
            </div>
        @else
            <x-empty-state :text="__('ui.overview.no_active_sprint')" />
        @endif
    </section>
</div>

@if ($summary['internal'])
<section class="card" x-data="{ attnTab: @js($summary['attention_tab']) }" data-attn-default="{{ $summary['attention_tab'] }}">
    <h2 class="text-lg font-bold text-brand-900 flex items-center gap-2"><i data-lucide="alert-triangle" class="w-5 h-5"></i>{{ __('ui.overview.needs_attention') }}</h2>
    <p class="text-xs text-gray-500 mb-3">{{ __('ui.overview.needs_attention_hint') }}</p>

    @php($attentionTabs = ['tickets' => __('ui.nav.tickets'), 'tasks' => __('ui.nav.tasks'), 'blocked' => __('ui.tasks.blocked')])
    <div class="flex flex-wrap gap-2 border-b mb-3" role="tablist">
        @foreach ($attentionTabs as $name => $label)
            <button type="button" role="tab" data-attn-tab="{{ $name }}" @click="attnTab = '{{ $name }}'" :aria-selected="attnTab === '{{ $name }}'"
                    :class="attnTab === '{{ $name }}' ? 'border-b-2 border-green-700 font-semibold text-brand-900' : 'text-gray-600'" class="px-3 py-2 text-sm">
                {{ $label }} <span class="ms-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs" data-attn-count="{{ $name }}">{{ $summary['attention'][$name]['total'] }}</span>
            </button>
        @endforeach
    </div>

    @foreach ($attentionTabs as $name => $label)
        <div role="tabpanel" data-attn-panel="{{ $name }}" x-show="attnTab === '{{ $name }}'" @if ($name !== $summary['attention_tab']) x-cloak @endif>
            <p class="text-xs text-gray-500 mb-2">{{ __('overview.attention.hint_'.$name) }}</p>
            @include('overview._attention-table', ['rows' => $summary['attention'][$name]['items'], 'total' => $summary['attention'][$name]['total'], 'showReason' => $name === 'blocked'])
        </div>
    @endforeach
</section>
@endif
@endsection