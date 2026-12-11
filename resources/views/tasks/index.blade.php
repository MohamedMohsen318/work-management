@extends('layouts.app')
@section('title', __('ui.nav.tasks'))
@section('crumb', __('ui.nav.tasks'))
@section('content')
<x-page-header :title="__('ui.nav.tasks')">
    @can('create', \App\Models\Task::class)<a href="{{ route('tasks.create') }}" class="btn-primary"><i data-lucide="plus" class="w-4 h-4"></i>{{ __('ui.tasks.create') }}</a>@endcan
</x-page-header>

<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <x-stat-card :label="__('ui.tasks.active')" :value="$stats['active']['value']" :delta="$stats['active']['delta']" icon="clipboard-check" :hint="__('ui.common.vs_7_days')" />
    <x-stat-card :label="__('ui.sprints.completed')" :value="$stats['completed']['value']" :delta="$stats['completed']['delta']" icon="check" :hint="__('ui.common.vs_7_days')" />
    <x-stat-card :label="__('ui.tasks.blocked')" :value="$stats['blocked']['value']" :delta="$stats['blocked']['delta']" lower-is-better icon="ban" :hint="__('ui.common.vs_7_days')" />
    <x-stat-card :label="__('ui.overview.overdue')" :value="$stats['overdue']['value']" :delta="$stats['overdue']['delta']" lower-is-better icon="calendar" :hint="__('ui.common.vs_7_days')" />
</div>

<form method="GET" action="{{ route('tasks.index') }}" class="flex flex-wrap items-start gap-2">
    <div class="relative flex-1 min-w-[220px]"><i data-lucide="search" class="w-4 h-4 absolute start-3 top-2.5 text-gray-400"></i><input name="q" value="{{ $filters['q'] ?? '' }}" class="input ps-9" placeholder="{{ __('ui.tasks.search') }}"></div>
    <x-filter-select name="sprint" :label="__('ui.tasks.sprint_or_backlog')" :options="['backlog' => __('ui.nav.backlog')] + $sprints->pluck('name', 'id')->all()" :value="$filters['sprint'] ?? null" />
    <x-filter-select name="priority" :label="__('ui.common.priority')" :options="\App\Enums\Priority::options()" :value="$filters['priority'] ?? null" />
    <x-filter-select name="status" :label="__('ui.common.status')" :options="\App\Enums\TaskStatus::options()" :value="$filters['status'] ?? null" />
    <div class="relative" x-data="{ open: false }">
        <button type="button" @click="open = !open" class="input w-auto font-semibold {{ ! empty($filters['assignee_ids']) ? 'border-green-600 text-brand-900' : '' }}">{{ __('ui.common.assignees') }} ({{ count($filters['assignee_ids'] ?? []) }}) ⌄</button>
        <div x-show="open" x-cloak @click.outside="open = false" class="absolute end-0 z-20 mt-1 w-64 bg-white border rounded-xl shadow-lg p-3 space-y-1.5 max-h-72 overflow-auto">
            @foreach ($users as $u)
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="assignee_ids[]" value="{{ $u->id }}" class="accent-green-700 w-4 h-4" @checked(in_array($u->id, $filters['assignee_ids'] ?? []))><span class="w-6 h-6 rounded-full bg-lime-soft grid place-items-center text-[9px] font-bold">{{ $u->initials }}</span>{{ $u->name }}</label>
            @endforeach
            <div class="flex justify-end pt-2"><button class="btn-primary text-xs py-1">{{ __('ui.common.apply') }}</button></div>
        </div>
    </div>
    <x-filter-select name="due" :label="__('ui.common.due_date')" :options="['overdue' => __('ui.tasks.due_overdue'), 'today' => __('ui.tasks.due_today'), 'week' => __('ui.tasks.due_week')]" :value="$filters['due'] ?? null" />
    @if ($filters)<a href="{{ route('tasks.index') }}" class="btn-outline"><i data-lucide="x" class="w-4 h-4"></i>{{ __('ui.common.clear') }}</a>@endif
</form>

<section class="card p-0"><div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>{{ __('ui.tickets.ref_title') }}</th><th>{{ __('ui.tasks.sprint_or_backlog') }}</th><th>{{ __('ui.common.priority') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.common.assignees') }}</th><th>{{ __('ui.tasks.checklist') }}</th><th>{{ __('ui.common.due_date') }}</th><th>{{ __('ui.common.updated') }}</th></tr></thead>
    <tbody>
    @forelse ($tasks as $task)
        @php($pct = $task->checklistPercent())
        <tr>
            <td class="wrap-cell"><a class="link" href="{{ route('tasks.show', $task) }}">{{ $task->reference }}</a><div class="text-xs text-gray-600">{{ $task->title }}</div></td>
            <td><span class="rounded-lg px-2.5 py-1 text-xs {{ $task->sprint ? 'bg-gray-100' : 'bg-indigo-50 text-indigo-700' }}">{{ $task->sprint?->name ?? __('ui.nav.backlog') }}</span></td>
            <td><x-badge :value="$task->priority" icon /></td>
            <td><x-badge :value="$task->status" /></td>
            <td><x-avatars :users="$task->assignees" /></td>
            <td><div class="flex items-center gap-2"><x-progress :value="$pct" :label="false" w="w-24" tone="bg-green-700" /><span class="text-xs">{{ $task->checklistItems->where('is_done', true)->count() }}/{{ $task->checklistItems->count() }}</span></div></td>
            <td class="{{ $task->isOverdue() ? 'text-red-600' : '' }}">{{ $task->due_date?->translatedFormat('M j, Y') ?? '—' }}</td>
            <td class="text-xs">{{ $task->updated_at->translatedFormat('M j, H:i') }}</td>
        </tr>
    @empty
        <x-empty-state :colspan="8" />
    @endforelse
    </tbody>
</table></div></section>
{{ $tasks->links() }}
@endsection
