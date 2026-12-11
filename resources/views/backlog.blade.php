@extends('layouts.app')
@section('title', __('ui.nav.backlog'))
@section('crumb', __('ui.nav.backlog'))
@section('content')
<x-page-header :title="__('ui.nav.backlog')" />
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <x-stat-card :label="__('ui.backlog.total')" :value="$stats['total']" icon="clipboard-check" tone="good" />
    <x-stat-card :label="__('ui.backlog.critical')" :value="$stats['critical']" icon="flame" tone="danger" />
    <x-stat-card :label="__('ui.backlog.unassigned')" :value="$stats['unassigned']" icon="users" tone="warn" />
    <x-stat-card :label="__('ui.overview.overdue')" :value="$stats['overdue']" icon="clock" tone="danger" />
</div>

<form method="GET" action="{{ route('backlog.index') }}" class="flex flex-wrap items-center gap-2">
    <div class="relative flex-1 min-w-[220px]"><i data-lucide="search" class="w-4 h-4 absolute start-3 top-2.5 text-gray-400"></i><input name="q" value="{{ $filters['q'] ?? '' }}" class="input ps-9" placeholder="{{ __('ui.backlog.search') }}"></div>
    <x-filter-select name="status" :label="__('ui.common.status')" :options="\App\Enums\TaskStatus::options()" :value="$filters['status'] ?? null" />
    <x-filter-select name="priority" :label="__('ui.common.priority')" :options="\App\Enums\Priority::options()" :value="$filters['priority'] ?? null" />
    <x-filter-select name="assignee" :label="__('ui.common.assignee')" :options="['none' => __('ui.backlog.unassigned')] + $users->pluck('name', 'id')->all()" :value="$filters['assignee'] ?? null" />
    <x-filter-select name="due" :label="__('ui.common.due_date')" :options="['overdue' => __('ui.tasks.due_overdue'), 'today' => __('ui.tasks.due_today'), 'week' => __('ui.tasks.due_week')]" :value="$filters['due'] ?? null" />
    @if ($filters)<a href="{{ route('backlog.index') }}" class="btn-outline"><i data-lucide="x" class="w-4 h-4"></i>{{ __('ui.common.clear') }}</a>@endif
</form>

@can('manage-backlog')
<form id="move-form" method="POST" action="{{ route('backlog.move') }}" x-data="{ ids: [], get count() { return this.ids.length }, destination: 'sprint' }" class="space-y-3">
    @csrf
    <div class="flex flex-wrap items-center gap-3">
        <span class="text-sm"><b x-text="count"></b> {{ __('ui.backlog.selected') }}</span>
        <button type="button" class="btn-primary" :disabled="!count" @click="$dispatch('open-modal', 'move')"><i data-lucide="layers" class="w-4 h-4"></i>{{ __('ui.backlog.move_selected') }}</button>
    </div>
@endcan
    <section class="card p-0"><div class="tbl-wrap"><table class="tbl">
        <thead><tr>@can('manage-backlog')<th class="w-8"></th>@endcan<th>{{ __('ui.nav.tasks') }}</th><th>{{ __('ui.common.team') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.common.priority') }}</th><th>{{ __('ui.common.assignees') }}</th><th>{{ __('ui.tasks.checklist') }}</th><th>{{ __('ui.common.due_date') }}</th><th>{{ __('ui.backlog.age') }}</th></tr></thead>
        <tbody>
        @forelse ($tasks as $task)
            @php($pct = $task->checklistPercent())
            <tr>
                @can('manage-backlog')<td><input type="checkbox" name="task_ids[]" value="{{ $task->id }}" x-model.number="ids" class="accent-green-700 w-4 h-4" aria-label="{{ $task->reference }}"></td>@endcan
                <td class="wrap-cell"><a class="font-semibold text-brand-800 hover:underline" href="{{ route('tasks.show', $task) }}">{{ $task->reference }}</a> <span class="ms-1">{{ $task->title }}</span></td>
                <td>{{ $task->team->name }}</td>
                <td><x-badge :value="$task->status" /></td>
                <td><x-badge :value="$task->priority" icon /></td>
                <td><x-avatars :users="$task->assignees" /></td>
                <td><div class="flex items-center gap-2"><span class="text-xs w-16">{{ $task->checklistItems->where('is_done', true)->count() }}/{{ $task->checklistItems->count() }} ({{ $pct }}%)</span><x-progress :value="$pct" :label="false" w="w-24" tone="bg-green-600" /></div></td>
                <td class="{{ $task->isOverdue() ? 'text-red-600' : '' }}"><span class="inline-flex items-center gap-1.5"><i data-lucide="calendar" class="w-4 h-4"></i>{{ $task->due_date?->translatedFormat('M d, Y') ?? '—' }}</span></td>
                <td>{{ $task->created_at->diffInDays(now()) }}{{ __('ui.common.d') }}</td>
            </tr>
        @empty
            <x-empty-state :colspan="9" />
        @endforelse
        </tbody>
    </table></div></section>

@can('manage-backlog')
    <x-modal name="move" :title="__('ui.backlog.move_title')" :open="$errors->has('sprint_id') || $errors->has('task_ids')">
        <div class="space-y-3">
            <p class="text-sm text-gray-500">{{ __('ui.backlog.move_text') }}</p>
            <label class="block border rounded-xl p-3 cursor-pointer" :class="destination === 'sprint' && 'border-green-700'">
                <span class="flex items-start gap-2"><input type="radio" name="destination" value="sprint" x-model="destination" class="mt-1 accent-green-700"><span><b>{{ __('ui.backlog.to_sprint') }}</b><span class="block text-xs text-gray-500">{{ __('ui.backlog.to_sprint_hint') }}</span></span></span>
                <div x-show="destination === 'sprint'" class="mt-3">
                    <select name="sprint_id" class="input @error('sprint_id') input-error @enderror">@foreach ($sprints as $s)<option value="{{ $s->id }}">{{ $s->name }} — {{ $s->team->name }} ({{ $s->start_date->translatedFormat('M j') }} – {{ $s->end_date->translatedFormat('M j') }})</option>@endforeach</select>
                    @error('sprint_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror @error('task_ids')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    <p class="text-xs text-green-800 mt-2 rounded-lg bg-lime-soft p-2">{{ __('ui.backlog.same_team') }}</p>
                </div>
            </label>
            <label class="block border rounded-xl p-3 cursor-pointer"><span class="flex items-start gap-2"><input type="radio" name="destination" value="backlog" x-model="destination" class="mt-1 accent-green-700"><span><b>{{ __('ui.backlog.keep') }}</b><span class="block text-xs text-gray-500">{{ __('ui.backlog.keep_hint') }}</span></span></span></label>
            <div class="flex justify-end gap-2"><button type="button" class="btn-outline" @click="show = false">{{ __('ui.common.cancel') }}</button><button class="btn-primary" x-text="destination === 'sprint' ? @js(__('ui.backlog.to_sprint')) : @js(__('ui.backlog.keep'))"></button></div>
        </div>
    </x-modal>
</form>
@endcan
{{ $tasks->links() }}
@endsection
