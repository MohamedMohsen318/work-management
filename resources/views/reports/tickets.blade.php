@extends('layouts.app')
@section('title', __('ui.nav.ticket_performance'))
@section('crumb', __('ui.nav.ticket_performance'))
@section('content')
@php($k = $report['kpis'])
@php($tk = $report['time_kpis'])
@php($mins = fn (int $m) => \App\Services\Reports\DurationFormatter::humanize($m * 60))
@php($colors = ['resolved' => '#0a4d2c', 'in_progress' => '#b6f03c', 'on_hold' => '#facc15', 'open' => '#d1d5db', 'reopened' => '#60a5fa', 'waiting_for_operations' => '#9ca3af', 'waiting_for_customer_response' => '#a78bfa', 'archived' => '#6b7280', 'draft' => '#e5e7eb'])
@php($cvr = $report['created_vs_resolved'])
@php($line = ['type' => 'line', 'data' => ['labels' => $cvr['labels'], 'datasets' => [['label' => __('ui.reports.created'), 'data' => $cvr['created'], 'borderColor' => '#0a4d2c', 'backgroundColor' => 'rgba(182,240,60,.12)', 'fill' => true, 'tension' => .35, 'pointRadius' => 2], ['label' => __('ui.reports.resolved'), 'data' => $cvr['resolved'], 'borderColor' => '#9be32a', 'tension' => .35, 'pointRadius' => 2]]], 'options' => ['plugins' => ['legend' => ['position' => 'top', 'align' => 'end']], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]]])
@php($dist = $report['status_distribution'])
@php($donut = ['type' => 'doughnut', 'data' => ['labels' => collect($dist['items'])->map(fn ($i) => $i['status']->label())->all(), 'datasets' => [['data' => collect($dist['items'])->pluck('value')->all(), 'backgroundColor' => collect($dist['items'])->map(fn ($i) => $colors[$i['status']->value])->all(), 'borderWidth' => 0]]], 'options' => ['cutout' => '68%', 'plugins' => ['legend' => ['display' => false]]]])
@php($owner = ['type' => 'bar', 'data' => ['labels' => [__('enums.workflow_owner.tech'), __('enums.workflow_owner.operations'), __('enums.workflow_owner.customer')], 'datasets' => [['data' => [$report['time_by_owner']['tech'], $report['time_by_owner']['operations'], $report['time_by_owner']['customer']], 'backgroundColor' => ['#0a4d2c', '#4d9a6a', '#b6f03c']]]], 'options' => ['indexAxis' => 'y', 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['beginAtZero' => true]]]])

<x-page-header :title="__('ui.nav.ticket_performance')" :subtitle="__('ui.reports.tickets_subtitle')">
    @can('exportReports', \App\Models\User::class)
    <a href="{{ route('reports.tickets.export', $filters) }}" class="btn-outline"><i data-lucide="download" class="w-4 h-4"></i>{{ __('ui.reports.export_csv') }}</a>
    @if (Route::has('reports.tickets.export.file'))
        <a href="{{ route('reports.tickets.export.file', ['format' => 'pdf'] + $filters) }}" class="btn-outline"><i data-lucide="file-text" class="w-4 h-4"></i>{{ __('report_export.export_pdf') }}</a>
        <a href="{{ route('reports.tickets.export.file', ['format' => 'xlsx'] + $filters) }}" class="btn-outline"><i data-lucide="sheet" class="w-4 h-4"></i>{{ __('report_export.export_xlsx') }}</a>
    @endif
    @endcan
</x-page-header>
@include('reports._filters', ['route' => 'reports.tickets', 'fields' => ['date', 'team', 'assignee', 'category', 'priority', 'kind', 'cluster']])

<div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3">
    <x-stat-card :label="__('ui.reports.created')" :value="number_format($k['created']['value'])" :delta="$k['created']['delta']" icon="ticket" :hint="__('ui.reports.vs_prior')" />
    <x-stat-card :label="__('ui.reports.resolved')" :value="number_format($k['resolved']['value'])" :delta="$k['resolved']['delta']" icon="circle-check" :hint="__('ui.reports.vs_prior')" />
    <x-stat-card :label="__('ui.reports.resolution_rate')" :value="$k['resolution_rate']['value'].'%'" :delta="$k['resolution_rate']['delta']" icon="target" :hint="__('ui.reports.vs_prior')" />
    <x-stat-card :label="__('ui.reports.mention_response')" :value="$mins($k['mention_response']['value'])" :delta="$k['mention_response']['delta']" lower-is-better icon="message-circle" :hint="__('ui.reports.vs_prior')" />
    <x-stat-card :label="__('ui.reports.responsible_action')" :value="$mins($k['responsible_action']['value'])" :delta="$k['responsible_action']['delta']" lower-is-better icon="zap" :hint="__('ui.reports.vs_prior')" />
    <x-stat-card :label="__('ui.reports.pending')" :value="number_format($k['pending']['value'])" :delta="$k['pending']['delta']" lower-is-better icon="layers" :hint="__('ui.reports.vs_prior')" />
</div>
<div class="grid md:grid-cols-3 gap-3">
    <x-stat-card :label="__('enums.workflow_owner.tech')" :value="$tk['tech']['value'].' h'" :delta="$tk['tech']['delta']" lower-is-better icon="laptop" tone="good" :hint="__('ui.reports.avg_per_ticket')" />
    <x-stat-card :label="__('enums.workflow_owner.operations')" :value="$tk['operations']['value'].' h'" :delta="$tk['operations']['delta']" lower-is-better icon="settings" tone="good" :hint="__('ui.reports.avg_per_ticket')" />
    <x-stat-card :label="__('enums.workflow_owner.customer')" :value="$tk['customer']['value'].' h'" :delta="$tk['customer']['delta']" lower-is-better icon="users" tone="good" :hint="__('ui.reports.avg_per_ticket')" />
</div>

<div class="grid xl:grid-cols-3 gap-4">
    <section class="card"><h2 class="card-title">{{ __('ui.reports.created_vs_resolved') }}</h2><div class="h-56"><canvas data-chart="{{ json_encode($line) }}"></canvas></div></section>
    <section class="card"><h2 class="card-title">{{ __('ui.reports.status_distribution') }}</h2>
        <div class="flex flex-wrap items-center gap-4">
            <div class="relative w-40 h-40 shrink-0"><canvas data-chart="{{ json_encode($donut) }}"></canvas><div class="absolute inset-0 grid place-items-center text-center pointer-events-none"><div><div class="text-2xl font-bold">{{ number_format($dist['total']) }}</div><div class="text-xs text-gray-600">{{ __('ui.nav.tickets') }}</div></div></div></div>
            <ul class="flex-1 min-w-[180px] space-y-1.5 text-xs">@foreach ($dist['items'] as $i)<li class="flex items-center justify-between gap-2"><span class="flex items-center gap-2"><span class="w-3 h-3 rounded-sm" style="background: {{ $colors[$i['status']->value] }}"></span>{{ $i['status']->label() }}</span><span class="tabular-nums">{{ number_format($i['value']) }} ({{ $i['percent'] }}%)</span></li>@endforeach</ul>
        </div></section>
    <section class="card"><h2 class="card-title">{{ __('ui.reports.time_by_owner') }}</h2><div class="h-56"><canvas data-chart="{{ json_encode($owner) }}"></canvas></div></section>
</div>

<section class="card grid grid-cols-2 md:grid-cols-6 gap-3 items-center text-center text-sm"><b class="text-start text-base text-brand-900">{{ __('ui.reports.aging') }}</b>
    @foreach ($report['aging'] as $a)<div class="rounded-xl py-2 {{ $a['danger'] ? 'bg-red-50 text-red-700' : '' }}"><div class="{{ $a['danger'] ? 'text-red-600' : 'text-gray-600' }}">{{ $a['label'] }} {{ __('ui.common.d') }}</div><b class="text-lg">{{ $a['count'] }}</b> <span class="text-xs">({{ $a['percent'] }}%)</span></div>@endforeach
</section>

<section class="card">
    <h2 class="card-title">{{ __('ui.reports.by_company') }}</h2>
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>{{ __('report_export.company') }}</th><th>{{ __('ui.reports.total') }}</th><th>{{ __('ui.reports.share') }}</th></tr></thead>
        <tbody>
        @forelse ($report['by_company']['items'] as $row)
            <tr><td class="wrap-cell">{{ $row['name'] }}</td><td class="tabular-nums">{{ number_format($row['count']) }}</td><td>{{ $row['percent'] }}%</td></tr>
        @empty
            <x-empty-state :colspan="3" />
        @endforelse
        </tbody>
    </table></div>
</section>

<div class="grid xl:grid-cols-2 gap-4">
    <section class="card">
        <h2 class="card-title">{{ __('reports.by_kind') }}</h2>
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>{{ __('reports.kind.company') }}</th><th>{{ __('ui.reports.total') }}</th><th>{{ __('ui.reports.share') }}</th></tr></thead>
            <tbody>
            @foreach ($report['by_kind']['items'] as $row)
                <tr><td class="wrap-cell">{{ $row['label'] }}</td><td class="tabular-nums">{{ number_format($row['count']) }}</td><td>{{ $row['percent'] }}%</td></tr>
            @endforeach
            </tbody>
        </table></div>
    </section>
    <section class="card">
        <h2 class="card-title">{{ __('reports.by_cluster.title') }}</h2>
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>{{ __('reports.cluster') }}</th><th>{{ __('reports.scope') }}</th><th>{{ __('ui.reports.total') }}</th><th>{{ __('ui.reports.share') }}</th></tr></thead>
            <tbody>
            @forelse ($report['by_cluster']['items'] as $row)
                <tr><td class="wrap-cell">{{ $row['name'] }}</td><td>{{ $row['scope'] ?? '—' }}</td><td class="tabular-nums">{{ number_format($row['count']) }}</td><td>{{ $row['percent'] }}%</td></tr>
            @empty
                <x-empty-state :colspan="4" />
            @endforelse
            </tbody>
        </table></div>
    </section>
</div>

<section class="card">
    <h2 class="card-title">{{ __('reports.closures') }}</h2>
    <div class="grid grid-cols-2 gap-3">
        <x-stat-card :label="__('reports.closed_with_open_tasks')" :value="number_format($report['closures']['closed_with_open_tasks'])" icon="alert-triangle" />
        <x-stat-card :label="__('reports.closed_company_ended')" :value="number_format($report['closures']['company_ended'])" icon="building-2" />
    </div>
</section>

<section class="card">
    <h2 class="text-lg font-bold text-brand-900 flex items-center gap-2"><i data-lucide="alert-triangle" class="w-5 h-5 text-red-600"></i>{{ __('ui.reports.needs_attention_tickets') }}</h2>
    <p class="text-xs text-gray-500 mb-3">{{ __('ui.reports.needs_attention_tickets_hint') }}</p>
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>{{ __('ui.reports.ticket_id') }}</th><th>{{ __('ui.common.title') }}</th><th>{{ __('ui.common.category') }}</th><th>{{ __('ui.common.priority') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.common.assignee') }}</th><th>{{ __('ui.common.team') }}</th><th>{{ __('ui.reports.aging_col') }}</th><th>{{ __('ui.common.updated') }}</th><th></th></tr></thead>
        <tbody>
        @forelse ($report['attention'] as $t)
            <tr><td><a class="link" href="{{ route('tickets.show', $t) }}">{{ $t->reference }}</a></td><td class="wrap-cell">{{ $t->title }}</td><td>{{ $t->category->label() }}</td><td><x-badge :value="$t->priority" icon /></td><td><x-badge :value="$t->status" /></td>
                <td>{{ $t->assignees->first()?->name ?? '—' }}</td><td>{{ $t->team->name }}</td><td class="text-red-600 font-medium">{{ $t->created_at->diffInDays(now()) }}{{ __('ui.common.d') }} {{ $t->created_at->diff(now())->h }}{{ __('ui.common.h') }}</td>
                <td class="text-xs">{{ $t->updated_at->translatedFormat('M j, H:i') }}</td><td><a href="{{ route('tickets.show', $t) }}" class="btn-primary py-1 px-3 text-xs">{{ __('ui.common.view') }}</a></td></tr>
        @empty<x-empty-state :colspan="10" :text="__('ui.overview.all_clear')" />@endforelse
        </tbody>
    </table></div>
</section>
@endsection
