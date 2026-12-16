@extends('layouts.app')
@section('title', __('ui.nav.task_performance'))
@section('crumb', __('ui.nav.task_performance'))
@section('content')
@php($k = $report['kpis'])
@php($colors = ['completed' => '#0a4d2c', 'in_progress' => '#b6f03c', 'blocked' => '#facc15', 'overdue' => '#f87171', 'to_do' => '#e5e7eb', 'ready_for_review' => '#86efac', 'cancelled' => '#9ca3af'])
@php($dist = $report['status_distribution'])
@php($statusLabel = fn (string $key) => $key === 'overdue' ? __('reports.overdue') : \App\Enums\TaskStatus::from($key)->label())
@php($donut = ['type' => 'doughnut', 'data' => ['labels' => collect($dist['items'])->map(fn ($i) => $statusLabel($i['key']))->all(), 'datasets' => [['data' => collect($dist['items'])->pluck('value')->all(), 'backgroundColor' => collect($dist['items'])->map(fn ($i) => $colors[$i['key']] ?? '#d1d5db')->all(), 'borderWidth' => 0]]], 'options' => ['cutout' => '68%', 'plugins' => ['legend' => ['display' => false]]]])
@php($prio = ['type' => 'bar', 'data' => ['labels' => collect($report['work_by_priority'])->map(fn ($p) => $p['priority']->label())->all(), 'datasets' => [['data' => collect($report['work_by_priority'])->pluck('value')->all(), 'backgroundColor' => ['#f87171', '#fb923c', '#b6f03c', '#0a4d2c']]]], 'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]]])
@php($cl = $report['checklist'])
@php($chk = ['type' => 'doughnut', 'data' => ['labels' => [__('ui.sprints.completed'), __('ui.reports.remaining')], 'datasets' => [['data' => [$cl['completed'], $cl['remaining']], 'backgroundColor' => ['#0a4d2c', '#e5e7eb'], 'borderWidth' => 0]]], 'options' => ['cutout' => '72%', 'plugins' => ['legend' => ['display' => false]]]])
@php($bvs = $report['backlog_vs_sprint'])
@php($bvsLabels = array_map(fn ($k) => __('reports.'.$k.'_of_period'), $bvs['labels']))
@php($bar = ['type' => 'bar', 'data' => ['labels' => $bvsLabels, 'datasets' => [['label' => __('ui.nav.backlog'), 'data' => $bvs['backlog'], 'backgroundColor' => '#b6f03c'], ['label' => __('ui.sprints.sprint'), 'data' => $bvs['sprint'], 'backgroundColor' => '#0a4d2c']]], 'options' => ['plugins' => ['legend' => ['position' => 'top', 'align' => 'end']], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]]])
@php($tr = $report['completion_trend'])
@php($trend = ['type' => 'line', 'data' => ['labels' => $tr['labels'], 'datasets' => [['data' => $tr['values'], 'borderColor' => '#0a4d2c', 'fill' => true, 'backgroundColor' => 'rgba(182,240,60,.18)', 'tension' => .3]]], 'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['min' => 0, 'max' => 100]]]])

<x-page-header :title="__('ui.nav.task_performance')" :subtitle="__('ui.reports.tasks_subtitle')" />
@include('reports._filters', ['route' => 'reports.tasks', 'fields' => ['date', 'team', 'assignee', 'priority', 'sprint']])

<div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3">
    <x-stat-card :label="__('ui.reports.created_tasks')" :value="number_format($k['created']['value'])" :delta="$k['created']['delta']" icon="clipboard" :hint="__('ui.reports.vs_prior')" />
    <x-stat-card :label="__('ui.reports.completed_tasks')" :value="number_format($k['completed']['value'])" :delta="$k['completed']['delta']" icon="check-circle" :hint="__('ui.reports.vs_prior')" />
    <x-stat-card :label="__('ui.reports.completion_rate')" :value="$k['completion_rate']['value'].'%'" :delta="$k['completion_rate']['delta']" icon="bar-chart" :hint="__('ui.reports.vs_prior')" />
    <x-stat-card :label="__('ui.tasks.blocked')" :value="$k['blocked']['value']" :delta="$k['blocked']['delta']" lower-is-better icon="ban" :hint="__('ui.reports.vs_prior')" />
    <x-stat-card :label="__('ui.overview.overdue')" :value="$k['overdue']['value']" icon="clock" :hint="__('ui.reports.now')" />
    <x-stat-card :label="__('ui.reports.cycle_time')" :value="$k['cycle_time']['value'].' '.__('ui.common.d')" :delta="$k['cycle_time']['delta']" lower-is-better icon="timer" :hint="__('ui.reports.vs_prior')" />
</div>

<div class="grid xl:grid-cols-3 gap-4">
    <section class="card"><h2 class="card-title">{{ __('ui.reports.task_status_distribution') }}</h2>
        <div class="flex flex-wrap items-center gap-4"><div class="relative w-40 h-40 shrink-0"><canvas data-chart="{{ json_encode($donut) }}"></canvas><div class="absolute inset-0 grid place-items-center text-center pointer-events-none"><div><div class="text-2xl font-bold">{{ $dist['total'] }}</div><div class="text-xs text-gray-600">{{ __('ui.nav.tasks') }}</div></div></div></div>
            <ul class="flex-1 min-w-[170px] space-y-1.5 text-xs">@foreach ($dist['items'] as $i)<li class="flex items-center justify-between gap-2"><span class="flex items-center gap-2"><span class="w-3 h-3 rounded-sm" style="background: {{ $colors[$i['key']] ?? '#d1d5db' }}"></span>{{ $statusLabel($i['key']) }}</span><span>{{ $i['value'] }} ({{ $i['percent'] }}%)</span></li>@endforeach</ul></div></section>
    <section class="card"><h2 class="card-title">{{ __('ui.reports.work_by_priority') }}</h2><div class="h-48"><canvas data-chart="{{ json_encode($prio) }}"></canvas></div></section>
    <section class="card"><h2 class="card-title">{{ __('ui.reports.checklist_completion') }}</h2>
        <div class="flex flex-wrap items-center gap-4"><div class="relative w-40 h-40 shrink-0"><canvas data-chart="{{ json_encode($chk) }}"></canvas><div class="absolute inset-0 grid place-items-center text-center pointer-events-none"><div><div class="text-2xl font-bold">{{ $cl['percent'] }}%</div><div class="text-xs text-gray-600">{{ __('ui.sprints.completed') }}</div></div></div></div>
            <ul class="flex-1 min-w-[150px] space-y-1.5 text-xs"><li class="flex justify-between"><span>{{ __('ui.sprints.completed') }}</span><span>{{ $cl['completed'] }}</span></li><li class="flex justify-between"><span>{{ __('ui.reports.remaining') }}</span><span>{{ $cl['remaining'] }}</span></li><li class="flex justify-between border-t pt-2"><b>{{ __('ui.reports.total_checklists') }}</b><b>{{ $cl['total'] }}</b></li></ul></div></section>
</div>
<div class="grid xl:grid-cols-5 gap-4">
    <section class="card xl:col-span-2"><h2 class="card-title">{{ __('ui.reports.backlog_vs_sprint') }}</h2><div class="h-52"><canvas data-chart="{{ json_encode($bar) }}"></canvas></div></section>
    <section class="card xl:col-span-3"><h2 class="card-title">{{ __('ui.reports.completion_trend') }}</h2><div class="h-52"><canvas data-chart="{{ json_encode($trend) }}"></canvas></div></section>
</div>

<section class="card">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-3"><h2 class="text-lg font-bold text-brand-900">{{ __('ui.reports.needs_attention_tasks') }}</h2><a href="{{ route('tasks.index', ['due' => 'overdue']) }}" class="btn-primary text-xs">{{ __('ui.reports.view_all_tasks') }} →</a></div>
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>{{ __('ui.reports.task_id') }}</th><th>{{ __('ui.common.title') }}</th><th>{{ __('ui.common.assignee') }}</th><th>{{ __('ui.common.team') }}</th><th>{{ __('ui.common.priority') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.common.due_date') }}</th><th>{{ __('ui.reports.days_overdue') }}</th><th>{{ __('ui.reports.blocker') }}</th><th></th></tr></thead>
        <tbody>
        @forelse ($report['attention'] as $t)
            <tr><td><a class="link underline" href="{{ route('tasks.show', $t) }}">{{ $t->reference }}</a></td><td class="wrap-cell">{{ $t->title }}</td><td>{{ $t->assignees->first()?->name ?? '—' }}</td><td>{{ $t->team->name }}</td><td><x-badge :value="$t->priority" /></td><td><x-badge :value="$t->status" /></td>
                <td>{{ $t->due_date?->translatedFormat('M j, Y') }}</td><td class="text-red-600 font-semibold">{{ $t->due_date && $t->due_date->isPast() ? (int) $t->due_date->diffInDays(now()) : 0 }}</td><td class="wrap-cell">{{ $t->blocked_reason ?: '—' }}</td>
                <td><a href="{{ route('tasks.show', $t) }}" class="btn-outline text-xs py-1 border-green-700">{{ __('ui.common.open') }} →</a></td></tr>
        @empty<x-empty-state :colspan="10" :text="__('ui.overview.all_clear')" />@endforelse
        </tbody>
    </table></div>
</section>
@endsection
