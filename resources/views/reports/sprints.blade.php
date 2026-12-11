@extends('layouts.app')
@section('title', __('ui.nav.sprint_performance'))
@section('crumb', __('ui.nav.sprint_performance'))
@section('content')
<x-page-header :title="__('ui.nav.sprint_performance')" :subtitle="__('ui.reports.sprints_subtitle')" />
@include('reports._filters', ['route' => 'reports.sprints', 'fields' => ['team', 'assignee', 'sprint', 'compare']])

@if ($report['sprint'] === null)
    <section class="card"><x-empty-state :text="__('ui.reports.no_sprint')" /></section>
@else
@php($k = $report['kpis'])
@php($sp = $report['sprint'])
@php($vel = $report['velocity'])
@php($velocity = ['type' => 'line', 'data' => ['labels' => $vel['labels'], 'datasets' => [['label' => __('ui.sprints.completed'), 'data' => $vel['completed'], 'borderColor' => '#0a4d2c', 'tension' => .2], ['label' => __('ui.reports.committed'), 'data' => $vel['committed'], 'borderColor' => '#9be32a', 'borderDash' => [5, 5], 'tension' => .2]]], 'options' => ['plugins' => ['legend' => ['position' => 'top', 'align' => 'end']], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]]])
@php($bd = $report['burndown'])
@php($burn = ['type' => 'line', 'data' => ['labels' => $bd['labels'], 'datasets' => [['label' => __('ui.reports.remaining_actual'), 'data' => $bd['actual'], 'borderColor' => '#0a4d2c'], ['label' => __('ui.reports.ideal'), 'data' => $bd['ideal'], 'borderColor' => '#9be32a', 'borderDash' => [5, 5]]]], 'options' => ['plugins' => ['legend' => ['position' => 'top', 'align' => 'end']], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]]])
@php($fc = $report['forecast'])
@php($prev = fn (string $key) => $k[$key]['previous'] !== null ? __('ui.reports.vs').' '.$k[$key]['previous'] : null)

<p class="text-sm text-gray-600 -mt-2">{{ $sp->name }} · {{ $sp->team->name }} · {{ $sp->start_date->translatedFormat('M j') }} – {{ $sp->end_date->translatedFormat('M j, Y') }} @if ($report['compare'])· {{ __('ui.reports.compared_with') }} {{ $report['compare']->name }}@endif</p>

<div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3">
    <x-stat-card :label="__('ui.reports.committed_tasks')" :value="$k['committed']['value']" :delta="$k['committed']['delta']" icon="clipboard-list" :hint="$prev('committed')" />
    <x-stat-card :label="__('ui.reports.completed_tasks')" :value="$k['completed']['value']" :delta="$k['completed']['delta']" icon="check-circle" :hint="$prev('completed')" />
    <x-stat-card :label="__('ui.reports.completion_rate')" :value="$k['completion_rate']['value'].'%'" :delta="$k['completion_rate']['delta']" icon="target" :hint="$prev('completion_rate')" />
    <x-stat-card :label="__('ui.reports.carried_over')" :value="$k['carried']['value']" :delta="$k['carried']['delta']" lower-is-better icon="corner-up-right" :hint="$prev('carried')" />
    <x-stat-card :label="__('ui.tasks.blocked')" :value="$k['blocked']['value']" :delta="$k['blocked']['delta']" lower-is-better icon="alert-triangle" :hint="$prev('blocked')" />
    <x-stat-card :label="__('ui.reports.checklist_completion')" :value="$k['checklist']['value'].'%'" :delta="$k['checklist']['delta']" icon="list-checks" :hint="$prev('checklist')" />
</div>

<div class="grid xl:grid-cols-2 gap-4">
    <section class="card"><h2 class="card-title">{{ __('ui.reports.velocity') }}</h2><div class="h-56"><canvas data-chart="{{ json_encode($velocity) }}"></canvas></div></section>
    <section class="card"><h2 class="card-title">{{ __('ui.reports.burndown') }} ({{ $sp->name }})</h2><div class="h-56"><canvas data-chart="{{ json_encode($burn) }}"></canvas></div></section>
    <section class="card"><div class="flex flex-wrap justify-between"><h2 class="card-title">{{ __('ui.reports.current_status') }}</h2><b class="text-sm">{{ $report['current']['done'] }} / {{ $report['current']['total'] }} {{ __('ui.nav.tasks') }} ({{ $report['current']['percent'] }}%)</b></div>
        <div class="h-7 rounded-md bg-gray-200 overflow-hidden"><div class="h-7 bg-brand-900 text-white text-xs font-semibold grid place-items-center" style="width: {{ $report['current']['percent'] }}%">{{ $report['current']['percent'] }}% {{ __('ui.sprints.completed') }}</div></div></section>
    <section class="card"><h2 class="card-title flex items-center gap-2"><i data-lucide="gauge" class="w-5 h-5"></i>{{ __('ui.reports.forecast') }}</h2>
        <div class="grid grid-cols-3 gap-2 rounded-xl bg-brand-50 p-4 text-sm">
            <div>{{ __('ui.reports.projected_completion') }}<div class="text-3xl font-bold text-brand-900">{{ $fc['percent'] }}%</div></div>
            <div class="border-x px-3">{{ __('ui.reports.projected_tasks') }}<div class="text-2xl font-bold mt-1">{{ $fc['done'] }} / {{ $fc['total'] }}</div></div>
            <div class="ps-3">{{ __('ui.reports.trend') }}<div class="mt-2"><span class="rounded-md px-2.5 py-1 text-xs font-bold {{ $fc['on_track'] ? 'bg-lime text-brand-900' : 'bg-red-100 text-red-700' }}">{{ $fc['on_track'] ? __('ui.reports.on_track') : __('ui.reports.at_risk') }}</span></div></div>
        </div></section>
</div>

<div class="grid xl:grid-cols-2 gap-4">
    <section class="card"><h2 class="card-title flex items-center gap-2"><i data-lucide="users" class="w-5 h-5"></i>{{ __('ui.reports.team_delivery') }}</h2>
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>{{ __('ui.common.assignee') }}</th><th>{{ __('ui.reports.committed') }}</th><th>{{ __('ui.sprints.completed') }}</th><th>{{ __('ui.reports.completion_rate') }}</th><th>{{ __('ui.reports.carried_over') }}</th><th>{{ __('ui.tasks.blocked') }}</th></tr></thead>
            <tbody>
            @forelse ($report['delivery'] as $row)<tr><td><x-user-chip :user="$row['user']" /></td><td>{{ $row['committed'] }}</td><td>{{ $row['completed'] }}</td><td>{{ number_format($row['rate'], 1) }}%</td><td>{{ $row['carried'] }}</td><td>{{ $row['blocked'] }}</td></tr>@empty<x-empty-state :colspan="6" />@endforelse
            @if ($report['delivery']->isNotEmpty())<tr class="bg-lime-soft font-bold"><td>{{ __('ui.reports.total') }}</td><td>{{ $k['committed']['value'] }}</td><td>{{ $k['completed']['value'] }}</td><td>{{ $k['completion_rate']['value'] }}%</td><td>{{ $k['carried']['value'] }}</td><td>{{ $k['blocked']['value'] }}</td></tr>@endif
            </tbody>
        </table></div></section>
    <section class="card"><h2 class="card-title flex items-center gap-2"><i data-lucide="corner-up-right" class="w-5 h-5"></i>{{ __('ui.reports.carry_over_tasks') }}</h2>
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>{{ __('ui.reports.task_id') }}</th><th>{{ __('ui.common.title') }}</th><th>{{ __('ui.common.priority') }}</th><th>{{ __('ui.reports.moved_to') }}</th><th>{{ __('ui.reports.carry_reason') }}</th></tr></thead>
            <tbody>
            @forelse ($report['carry_over'] as $t)<tr><td><a class="link" href="{{ route('tasks.show', $t) }}">{{ $t->reference }}</a></td><td class="wrap-cell">{{ $t->title }}</td><td><x-badge :value="$t->priority" /></td><td>{{ $t->sprint?->name ?? __('ui.nav.backlog') }}</td><td class="wrap-cell">{{ $t->carry_over_reason }}</td></tr>@empty<x-empty-state :colspan="5" />@endforelse
            </tbody>
        </table></div></section>
</div>
@endif
@endsection
