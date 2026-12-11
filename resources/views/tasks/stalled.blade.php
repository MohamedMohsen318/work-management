@extends('layouts.app')
@section('title', __('task_area.stalled.title'))
@section('crumb', __('task_area.stalled.title'))
@section('content')
<x-page-header :title="__('task_area.stalled.title')" :subtitle="__('task_area.stalled.intro')" />

<section class="card p-0"><div class="tbl-wrap"><table class="tbl">
    <thead><tr>
        <th>{{ __('task_area.stalled.task') }}</th>
        <th>{{ __('task_area.stalled.team') }}</th>
        <th>{{ __('task_area.stalled.sprint') }}</th>
        <th>{{ __('task_area.stalled.reason') }}</th>
        <th>{{ __('task_area.stalled.stalled_for') }}</th>
        <th>{{ __('task_area.stalled.assignees') }}</th>
        <th>{{ __('task_area.stalled.move_to') }}</th>
    </tr></thead>
    <tbody>
    @forelse ($tasks as $task)
        @php($targets = $sprints->where('team_id', $task->team_id)->where('id', '!=', $task->sprint_id))
        <tr>
            <td class="wrap-cell"><a class="font-semibold text-brand-800 hover:underline" href="{{ route('tasks.show', $task) }}">{{ $task->reference }}</a> <span class="ms-1">{{ $task->title }}</span></td>
            <td>{{ $task->team->name }}</td>
            <td>{{ $task->sprint->name }}</td>
            <td class="wrap-cell">{{ $task->blocked_reason ?? '—' }}</td>
            <td>{{ $task->blocked_at ? (int) $task->blocked_at->diffInDays(now()) : 0 }}{{ __('ui.common.d') }}</td>
            <td><x-avatars :users="$task->assignees" /></td>
            <td>
                @can('moveStalled', $task)
                <form method="POST" action="{{ route('tasks.stalled.move', $task) }}" class="flex items-center gap-2">
                    @csrf
                    <select name="sprint_id" class="input" aria-label="{{ __('task_area.stalled.move_to') }}">
                        <option value="">{{ __('task_area.stalled.to_backlog') }}</option>
                        @foreach ($targets as $target)
                            <option value="{{ $target->id }}">{{ $target->name }} ({{ $target->start_date->translatedFormat('M j') }} – {{ $target->end_date->translatedFormat('M j') }})</option>
                        @endforeach
                    </select>
                    <button class="btn-primary">{{ __('task_area.stalled.move') }}</button>
                </form>
                @else
                <span class="text-xs text-gray-500">{{ __('task_area.stalled.read_only') }}</span>
                @endcan
            </td>
        </tr>
    @empty
        <x-empty-state :colspan="7" />
    @endforelse
    </tbody>
</table></div></section>
{{ $tasks->links() }}
@endsection
