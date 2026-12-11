@extends('layouts.app')
@section('title', __('task_planning.workload.title'))
@section('crumb', __('task_planning.workload.title'))
@section('content')
<x-page-header :title="__('task_planning.workload.title')" :subtitle="__('task_planning.workload.intro')" />

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <x-tasks.backlog-card />
    <x-tasks.health-card />
</div>

<section class="card p-0"><div class="tbl-wrap"><table class="tbl">
    <thead><tr>
        <th>{{ __('task_planning.workload.assignee') }}</th>
        <th>{{ __('task_planning.workload.open') }}</th>
        <th>{{ __('task_planning.workload.in_progress') }}</th>
        <th>{{ __('task_planning.workload.blocked') }}</th>
        <th>{{ __('task_planning.workload.overdue') }}</th>
        <th>{{ __('task_planning.workload.points') }}</th>
        <th>{{ __('task_planning.workload.status') }}</th>
    </tr></thead>
    <tbody>
    @forelse ($workload['rows'] as $row)
        <tr>
            <td class="font-medium">{{ $row['name'] }}</td>
            <td>{{ $row['open'] }}</td>
            <td>{{ $row['in_progress'] }}</td>
            <td>{{ $row['blocked'] }}</td>
            <td class="{{ $row['overdue'] > 0 ? 'text-red-600' : '' }}">{{ $row['overdue'] }}</td>
            <td>{{ $row['points'] }}</td>
            <td>
                @if ($row['overloaded'])
                    <span class="inline-flex rounded-full bg-red-100 text-red-700 px-2.5 py-0.5 text-xs font-medium">{{ __('task_planning.workload.overloaded') }}</span>
                @else
                    <span class="inline-flex rounded-full bg-green-100 text-green-700 px-2.5 py-0.5 text-xs font-medium">{{ __('task_planning.workload.balanced') }}</span>
                @endif
            </td>
        </tr>
    @empty
        <x-empty-state :colspan="7" />
    @endforelse
        <tr class="bg-gray-50">
            <td class="font-medium text-gray-600">{{ __('task_planning.workload.unassigned') }}</td>
            <td>{{ $workload['unassigned'] }}</td>
            <td colspan="5"></td>
        </tr>
    </tbody>
</table></div></section>
<p class="text-xs text-gray-500">{{ __('task_planning.workload.legend', ['points' => $overloadPoints, 'wip' => $wipLimit]) }}</p>
@endsection
