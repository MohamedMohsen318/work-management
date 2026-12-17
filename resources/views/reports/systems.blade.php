@extends('layouts.app')
@section('title', __('reports.system_report'))
@section('crumb', __('reports.system_report'))
@section('content')
@php($line = ['type' => 'line', 'data' => ['labels' => $report['over_time']['labels'], 'datasets' => [['label' => __('company.general'), 'data' => $report['over_time']['counts'], 'borderColor' => '#0a4d2c', 'backgroundColor' => 'rgba(182,240,60,.12)', 'fill' => true, 'tension' => .35, 'pointRadius' => 2]]], 'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]]])
<x-page-header :title="__('reports.system_report')" :subtitle="__('reports.system_report_subtitle')" />
@include('reports._filters', ['route' => 'reports.systems', 'fields' => ['date', 'team']])

<div class="grid grid-cols-2 lg:grid-cols-3 gap-3">
    <x-stat-card :label="__('company.general')" :value="number_format($report['total'])" icon="server" />
</div>

<section class="card"><h2 class="card-title">{{ __('reports.general_over_time') }}</h2><div class="h-56"><canvas data-chart="{{ json_encode($line) }}"></canvas></div></section>

<section class="card">
    <h2 class="card-title">{{ __('reports.by_cluster.title') }}</h2>
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>{{ __('reports.cluster') }}</th><th>{{ __('reports.occurrences') }}</th><th>{{ __('reports.companies') }}</th><th>{{ __('reports.linked_tickets') }}</th></tr></thead>
        <tbody>
        @forelse ($report['by_cluster'] as $row)
            <tr><td class="wrap-cell">{{ $row['title'] }}</td><td class="tabular-nums">{{ number_format($row['occurrences']) }}</td><td class="tabular-nums">{{ number_format($row['companies']) }}</td><td class="wrap-cell">{{ implode(', ', $row['tickets']) }}</td></tr>
        @empty
            <x-empty-state :colspan="4" />
        @endforelse
        </tbody>
    </table></div>
</section>

<section class="card">
    <h2 class="card-title">{{ __('reports.by_team') }}</h2>
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>{{ __('ui.common.team') }}</th><th>{{ __('reports.total') }}</th></tr></thead>
        <tbody>
        @forelse ($report['by_team'] as $row)
            <tr><td>{{ $row['team'] ?? '—' }}</td><td class="tabular-nums">{{ number_format($row['count']) }}</td></tr>
        @empty
            <x-empty-state :colspan="2" />
        @endforelse
        </tbody>
    </table></div>
</section>
@endsection
