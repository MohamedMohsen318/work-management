@extends('layouts.app')
@section('title', $sprint->name)
@section('crumb', $sprint->name)
@php($crumbs = [__('ui.nav.sprints'), $sprint->name])
@section('content')
@php($s = $overview['stats'])
@php($chart = ['type' => 'doughnut', 'data' => ['labels' => [__('enums.task_status.completed'), __('ui.sprints.in_progress'), __('enums.task_status.blocked'), __('ui.overview.not_started')], 'datasets' => [['data' => [$s['completed'], $s['in_progress'], $s['blocked'], $s['not_started']], 'backgroundColor' => ['#2e9e34', '#3b82f6', '#ef4444', '#d1d5db'], 'borderWidth' => 0]]], 'options' => ['cutout' => '68%', 'plugins' => ['legend' => ['display' => false]]]])
<div class="flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="text-2xl md:text-3xl font-bold text-brand-900 flex flex-wrap items-center gap-3">{{ $sprint->name }} <x-badge :value="$sprint->status" /></h1>
        <p class="text-sm text-gray-600 mt-1 flex flex-wrap gap-x-4 gap-y-1">
            <span class="flex items-center gap-1.5"><i data-lucide="calendar" class="w-4 h-4"></i>{{ $sprint->start_date->translatedFormat('M j, Y') }} – {{ $sprint->end_date->translatedFormat('M j, Y') }} ({{ trans_choice('ui.common.days', $sprint->durationInDays(), ['count' => $sprint->durationInDays()]) }})</span>
            <span class="flex items-center gap-1.5"><i data-lucide="users" class="w-4 h-4"></i>{{ $sprint->team->name }}</span>
            <span class="flex items-center gap-1.5"><i data-lucide="layers" class="w-4 h-4"></i>{{ trans_choice('ui.sprints.tasks_count', $s['total'], ['count' => $s['total']]) }}</span>
        </p>
        <p class="text-sm text-gray-500 mt-1">{{ $sprint->goal }}</p>
    </div>
    <div class="flex flex-wrap gap-2" x-data>
        @can('update', $sprint)
            @unless ($sprint->status->isClosed())<a href="{{ route('sprints.edit', $sprint) }}" class="btn-outline"><i data-lucide="pencil" class="w-4 h-4"></i>{{ __('ui.sprints.edit') }}</a>@endunless
            @if ($sprint->status === \App\Enums\SprintStatus::Planned)<form method="POST" action="{{ route('sprints.activate', $sprint) }}">@csrf<button class="btn-outline"><i data-lucide="play-circle" class="w-4 h-4"></i>{{ __('ui.sprints.activate') }}</button></form>@endif
        @endcan
        @can('complete', $sprint)
            @if ($sprint->status === \App\Enums\SprintStatus::Active)<button type="button" class="btn-primary" @click="$dispatch('open-modal', 'complete')"><i data-lucide="check" class="w-4 h-4"></i>{{ __('ui.sprints.complete') }}</button>@endif
            @unless ($sprint->status->isClosed())<form method="POST" action="{{ route('sprints.cancel', $sprint) }}" onsubmit="return confirm(@js(__('ui.sprints.confirm_cancel')))">@csrf<button class="btn-danger">{{ __('ui.sprints.cancel') }}</button></form>@endunless
        @endcan
    </div>
</div>

<div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3">
    <x-stat-card :label="__('ui.sprints.total')" :value="$s['total']" icon="clipboard" />
    <x-stat-card :label="__('ui.sprints.completed')" :value="$s['completed']" icon="check-circle" />
    <x-stat-card :label="__('ui.sprints.in_progress')" :value="$s['in_progress']" icon="play-circle" />
    <x-stat-card :label="__('ui.tasks.blocked')" :value="$s['blocked']" icon="ban" />
    <x-stat-card :label="__('ui.overview.overdue')" :value="$s['overdue']" icon="calendar" />
    <x-stat-card :label="__('ui.sprints.progress')" :value="$s['percent'].'%'" icon="flag"><div class="mt-1 flex items-center gap-2"><x-progress :value="$s['percent']" :label="false" w="w-full" tone="bg-lime" /><span class="text-xs text-gray-600 whitespace-nowrap">{{ $s['completed'] }} / {{ $s['total'] }}</span></div></x-stat-card>
</div>

<div class="grid xl:grid-cols-[minmax(0,1fr)_26rem] gap-4">
    <div class="space-y-4 min-w-0">
        <section class="card">
            <h2 class="text-lg font-bold text-brand-900 flex items-center gap-2 mb-3"><i data-lucide="clipboard-list" class="w-5 h-5"></i>{{ __('ui.sprints.sprint_tasks') }} ({{ $s['total'] }})</h2>
            <div class="tbl-wrap"><table class="tbl">
                <thead><tr><th>#</th><th>{{ __('ui.nav.tasks') }}</th><th>{{ __('ui.common.assignee') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.common.priority') }}</th><th>{{ __('ui.tasks.checklist') }}</th><th>{{ __('ui.common.due_date') }}</th></tr></thead>
                <tbody>
                @forelse ($overview['tasks'] as $task)
                    <tr>
                        <td><a class="link" href="{{ route('tasks.show', $task) }}">{{ $task->reference }}</a></td>
                        <td class="wrap-cell">{{ $task->title }}</td>
                        <td>@foreach ($task->assignees->take(2) as $a)<x-user-chip :user="$a" />@break @endforeach @if ($task->assignees->count() > 1)<span class="text-xs text-gray-500">+{{ $task->assignees->count() - 1 }}</span>@endif</td>
                        <td><x-badge :value="$task->status" /></td>
                        <td><x-badge :value="$task->priority" icon /></td>
                        <td><div class="flex items-center gap-2"><span class="text-xs w-8">{{ $task->checklistItems->where('is_done', true)->count() }}/{{ $task->checklistItems->count() }}</span><x-progress :value="$task->checklistPercent()" :label="false" w="w-20" tone="bg-green-600" /></div></td>
                        <td class="{{ $task->isOverdue() ? 'text-red-600' : '' }}">{{ $task->due_date?->translatedFormat('M j, Y') ?? '—' }}</td>
                    </tr>
                @empty
                    <x-empty-state :colspan="7" />
                @endforelse
                </tbody>
            </table></div>
        </section>

        <section class="rounded-2xl border border-red-200 bg-red-50/60 p-4">
            <h2 class="text-lg font-bold text-brand-900 flex items-center gap-2 mb-3"><i data-lucide="ban" class="w-5 h-5 text-red-600"></i>{{ __('ui.sprints.blocked_tasks') }} ({{ $overview['blocked']->count() }})</h2>
            <div class="tbl-wrap"><table class="tbl">
                <thead><tr><th>#</th><th>{{ __('ui.nav.tasks') }}</th><th>{{ __('ui.common.assignee') }}</th><th>{{ __('ui.tasks.blocked_reason') }}</th><th>{{ __('ui.sprints.blocked_since') }}</th><th>{{ __('ui.common.due_date') }}</th></tr></thead>
                <tbody>
                @forelse ($overview['blocked'] as $task)
                    <tr><td><a class="link" href="{{ route('tasks.show', $task) }}">{{ $task->reference }}</a></td><td class="wrap-cell">{{ $task->title }}</td><td>{{ $task->assignees->pluck('name')->join(', ') }}</td><td class="wrap-cell">{{ $task->blocked_reason }}</td><td>{{ $task->blocked_at?->translatedFormat('M j, Y') }}</td><td class="{{ $task->isOverdue() ? 'text-red-600' : '' }}">{{ $task->due_date?->translatedFormat('M j, Y') }}</td></tr>
                @empty
                    <x-empty-state :colspan="6" :text="__('ui.sprints.no_blocked')" />
                @endforelse
                </tbody>
            </table></div>
        </section>
    </div>

    <div class="space-y-4 min-w-0">
        <section class="card"><h2 class="text-lg font-bold text-brand-900 mb-3">{{ __('ui.sprints.workload') }}</h2>
            <div class="tbl-wrap"><table class="tbl">
                <thead><tr><th>{{ __('ui.common.assignee') }}</th><th>{{ __('ui.sprints.assigned') }}</th><th>{{ __('ui.sprints.completed') }}</th><th>{{ __('ui.sprints.progress') }}</th></tr></thead>
                <tbody>
                @forelse ($overview['workload'] as $row)
                    <tr><td><x-user-chip :user="$row['user']" /></td><td>{{ $row['assigned'] }}</td><td>{{ $row['completed'] }}</td><td><div class="flex items-center gap-2"><span class="text-xs w-8">{{ $row['percent'] }}%</span><x-progress :value="$row['percent']" :label="false" w="w-12" tone="bg-green-600" /></div></td></tr>
                @empty
                    <x-empty-state :colspan="4" />
                @endforelse
                </tbody>
            </table></div>
        </section>
        <section class="card"><h2 class="text-lg font-bold text-brand-900 mb-3">{{ __('ui.sprints.breakdown') }}</h2>
            <div class="flex flex-wrap items-center gap-4">
                <div class="relative w-44 h-44 shrink-0"><canvas data-chart="{{ json_encode($chart) }}"></canvas><div class="absolute inset-0 grid place-items-center text-center pointer-events-none"><div><div class="text-3xl font-bold">{{ $s['total'] }}</div><div class="text-xs text-gray-600">{{ __('ui.nav.tasks') }}</div></div></div></div>
                <ul class="flex-1 min-w-[160px] space-y-2 text-sm">
                    @foreach ([[__('enums.task_status.completed'), $s['completed'], 'bg-green-600'], [__('ui.sprints.in_progress'), $s['in_progress'], 'bg-blue-500'], [__('enums.task_status.blocked'), $s['blocked'], 'bg-red-500'], [__('ui.overview.not_started'), $s['not_started'], 'bg-gray-300']] as [$label, $count, $color])
                        <li class="flex items-center justify-between gap-3"><span class="flex items-center gap-2"><span class="w-3 h-3 rounded-sm {{ $color }}"></span>{{ $label }}</span><span>{{ $count }} ({{ $s['total'] ? round($count / $s['total'] * 100) : 0 }}%)</span></li>
                    @endforeach
                </ul>
            </div>
        </section>
        <section class="card"><h2 class="text-lg font-bold text-brand-900 mb-3">{{ __('ui.common.activity') }}</h2><x-activity-feed :activities="$activities" /></section>
    </div>
</div>

@can('complete', $sprint)
@if ($sprint->status === \App\Enums\SprintStatus::Active)
<x-modal name="complete" :title="__('ui.sprints.complete_title', ['name' => $sprint->name])" max-width="max-w-3xl" :open="$errors->hasAny(['mode', 'destination_sprint_id'])">
    <form method="POST" action="{{ route('sprints.complete', $sprint) }}" class="space-y-4" novalidate x-data="{ mode: @js(old('mode', 'next_sprint')) }">
        @csrf
        <p class="text-sm text-gray-600">{{ __('ui.sprints.complete_text', ['name' => $sprint->name, 'team' => $sprint->team->name]) }}</p>
        <div class="grid grid-cols-2 md:grid-cols-5 gap-3 text-sm">
            @foreach ([[__('ui.sprints.total'), $preview['total'], 'clipboard', ''], [__('ui.sprints.completed'), $preview['completed'], 'check-circle', 'bg-lime-soft'], [__('enums.task_status.cancelled'), $preview['cancelled'], 'x-circle', ''], [__('ui.sprints.unfinished'), $preview['unfinished']->count(), 'clock', 'bg-amber-50'], [__('enums.task_status.draft'), $preview['draft'], 'file-text', '']] as [$label, $value, $icon, $bg])
                <div class="rounded-xl border p-3 {{ $bg }}"><div class="flex items-center gap-2"><i data-lucide="{{ $icon }}" class="w-5 h-5"></i>{{ $label }}</div><div class="text-2xl font-bold ms-7">{{ $value }}</div></div>
            @endforeach
        </div>
        <h3 class="font-bold text-brand-900">{{ __('ui.sprints.choose_unfinished') }}</h3>
        @foreach ($modes as $mode)
            <label class="block border rounded-xl p-3 cursor-pointer" :class="mode === '{{ $mode->value }}' ? 'bg-lime-soft border-green-600' : 'border-gray-200'">
                <span class="flex items-start gap-2"><input type="radio" name="mode" value="{{ $mode->value }}" x-model="mode" class="mt-1 accent-green-700"><span><b>{{ $mode->label() }}</b></span></span>
            </label>
        @endforeach
        @error('mode')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
        <div x-show="mode === 'next_sprint'">
            <x-field name="destination_sprint_id" :label="__('ui.sprints.destination')" required>
                <select name="destination_sprint_id" id="destination_sprint_id" class="input @error('destination_sprint_id') input-error @enderror">
                    <option value="">—</option>@foreach ($preview['destinations'] as $dest)<option value="{{ $dest->id }}" @selected(old('destination_sprint_id') == $dest->id)>{{ $dest->name }} ({{ $dest->start_date->translatedFormat('M j') }} – {{ $dest->end_date->translatedFormat('M j') }})</option>@endforeach
                </select>
            </x-field>
            @if ($preview['destinations']->isEmpty() && $preview['unfinished']->isNotEmpty())<p class="text-xs text-amber-700 mt-1">{{ __('ui.sprints.no_destination') }}</p>@endif
        </div>
        <h3 class="font-bold text-brand-900">{{ __('ui.sprints.unfinished') }} ({{ $preview['unfinished']->count() }})</h3>
        <div class="tbl-wrap rounded-xl border"><table class="tbl"><thead><tr><th>{{ __('ui.common.reference') }}</th><th>{{ __('ui.common.title') }}</th><th>{{ __('ui.common.assignee') }}</th><th>{{ __('ui.common.status') }}</th></tr></thead>
            <tbody>@forelse ($preview['unfinished'] as $task)<tr><td>{{ $task->reference }}</td><td class="wrap-cell">{{ $task->title }}</td><td>{{ $task->assignees->pluck('name')->join(', ') }}</td><td><x-badge :value="$task->status" /></td></tr>@empty<x-empty-state :colspan="4" />@endforelse</tbody></table></div>
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm flex gap-2"><i data-lucide="alert-triangle" class="w-5 h-5 text-amber-600 shrink-0"></i><div><b>{{ __('ui.sprints.attention') }}</b><div class="text-xs text-gray-700">{{ __('ui.sprints.attention_text') }}</div></div></div>
        <div class="flex justify-end gap-2 border-t pt-3"><button type="button" class="btn-outline" @click="show = false">{{ __('ui.common.cancel') }}</button><button class="btn-primary">{{ __('ui.sprints.complete') }}</button></div>
    </form>
</x-modal>
@endif
@endcan
@endsection
