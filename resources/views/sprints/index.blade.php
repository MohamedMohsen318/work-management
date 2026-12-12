@extends('layouts.app')
@section('title', __('ui.nav.sprints'))
@section('crumb', __('ui.nav.sprints'))
@section('content')
<x-page-header :title="__('ui.nav.sprints')">
    @can('create', \App\Models\Sprint::class)<a href="{{ route('sprints.create') }}" class="btn-primary"><i data-lucide="plus" class="w-4 h-4"></i>{{ __('ui.sprints.create') }}</a>@endcan
</x-page-header>

<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <x-stat-card :label="__('enums.sprint_status.active')" :value="$stats['active']" icon="play-circle" :hint="__('ui.sprints.in_progress_hint')" />
    <x-stat-card :label="__('enums.sprint_status.planned')" :value="$stats['planned']" icon="calendar" :hint="__('ui.sprints.scheduled_hint')" />
    <x-stat-card :label="__('enums.sprint_status.completed')" :value="$stats['completed']" icon="check" :hint="__('ui.sprints.finished_hint')" />
    <x-stat-card :label="__('enums.sprint_status.cancelled')" :value="$stats['cancelled']" icon="x-circle" :hint="__('ui.sprints.cancelled_hint')" />
</div>

<form method="GET" action="{{ route('sprints.index') }}" class="flex flex-wrap items-center gap-2">
    <div class="relative flex-1 min-w-[220px]"><i data-lucide="search" class="w-4 h-4 absolute start-3 top-2.5 text-gray-400"></i><input name="q" value="{{ $filters['q'] ?? '' }}" class="input ps-9" placeholder="{{ __('ui.sprints.search') }}"></div>
    <x-filter-select name="status" :label="__('ui.common.status')" :options="collect($statuses)->mapWithKeys(fn ($status) => [$status->value => $status->label()])" :value="$filters['status'] ?? null" />
    <x-filter-select name="team_id" :label="__('ui.common.team')" :options="$teams->pluck('name', 'id')" :value="$filters['team_id'] ?? null" />
    @if ($filters)<a href="{{ route('sprints.index') }}" class="btn-outline"><i data-lucide="x" class="w-4 h-4"></i>{{ __('ui.common.clear') }}</a>@endif
</form>

<section class="card p-0"><h2 class="text-lg font-bold text-brand-900 p-4 pb-2">{{ __('ui.nav.sprints') }} ({{ $sprints->total() }})</h2>
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>{{ __('ui.sprints.sprint') }}</th><th>{{ __('ui.common.team') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.sprints.date_range') }}</th><th>{{ __('ui.sprints.progress') }}</th><th>{{ __('ui.nav.tasks') }}</th><th>{{ __('ui.overview.overdue') }}</th><th>{{ __('ui.tickets.created_by') }}</th></tr></thead>
        <tbody>
        @forelse ($sprints as $sprint)
            @php($pct = $sprint->tasks_count ? (int) round($sprint->completed_tasks_count / $sprint->tasks_count * 100) : 0)
            <tr>
                <td><a class="link" href="{{ route('sprints.show', $sprint) }}">{{ $sprint->name }}</a></td>
                <td>{{ $sprint->team->name }}</td>
                <td><x-badge :value="$sprint->status" /></td>
                <td><span class="inline-flex items-center gap-1.5"><i data-lucide="calendar" class="w-4 h-4"></i>{{ $sprint->start_date->translatedFormat('M j, Y') }} – {{ $sprint->end_date->translatedFormat('M j, Y') }}</span></td>
                <td><div class="flex items-center gap-2"><span class="w-9 text-xs">{{ $pct }}%</span><x-progress :value="$pct" :label="false" w="w-28" /></div></td>
                <td>{{ $sprint->completed_tasks_count }} / {{ $sprint->tasks_count }}</td>
                <td><span class="rounded-md px-2.5 py-0.5 text-xs font-semibold {{ $sprint->overdue_tasks_count ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-600' }}">{{ $sprint->overdue_tasks_count }}</span></td>
                <td><x-user-chip :user="$sprint->creator" /></td>
            </tr>
        @empty
            <x-empty-state :colspan="8" />
        @endforelse
        </tbody>
    </table></div></section>
{{ $sprints->links() }}

<section class="rounded-2xl overflow-hidden border border-gray-200 bg-white">
    <div class="bg-brand-900 text-white px-4 py-3 font-semibold flex items-center gap-2 text-lg"><i data-lucide="alert-triangle" class="w-5 h-5"></i>{{ __('ui.sprints.blocked_tasks') }} ({{ $blocked->count() }})</div>
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>{{ __('ui.common.reference') }}</th><th>{{ __('ui.common.title') }}</th><th>{{ __('ui.sprints.current_sprint') }}</th><th>{{ __('ui.common.team') }}</th><th>{{ __('ui.common.assignees') }}</th><th>{{ __('ui.common.priority') }}</th><th>{{ __('ui.tasks.blocked_reason') }}</th></tr></thead>
        <tbody>
        @forelse ($blocked as $task)
            <tr>
                <td><a class="link" href="{{ route('tasks.show', $task) }}">{{ $task->reference }}</a></td>
                <td class="wrap-cell">{{ $task->title }}</td>
                <td>{{ $task->sprint?->name }}</td>
                <td>{{ $task->team->name }}</td>
                <td><span class="inline-flex items-center gap-2"><x-avatars :users="$task->assignees" />{{ $task->assignees->pluck('name')->join(', ') }}</span></td>
                <td><x-badge :value="$task->priority" icon /></td>
                <td class="wrap-cell text-xs">{{ $task->blocked_reason }}</td>
            </tr>
        @empty
            <x-empty-state :colspan="7" :text="__('ui.sprints.no_blocked')" />
        @endforelse
        </tbody>
    </table></div>
</section>
@endsection
