@extends('layouts.app')
@section('title', __('reports.company_report'))
@section('crumb', __('reports.company_report'))
@section('content')
@php($t = $report['totals'])
<x-page-header :title="__('reports.company_report')" :subtitle="__('reports.company_report_subtitle')" />
@include('reports._filters', ['route' => 'reports.companies', 'fields' => ['date', 'team', 'kind']])

<div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
    <x-stat-card :label="__('reports.companies')" :value="number_format($t['companies'])" icon="building-2" />
    <x-stat-card :label="__('reports.open')" :value="number_format($t['open'])" icon="circle-dot" />
    <x-stat-card :label="__('reports.closed')" :value="number_format($t['closed'])" icon="circle-check" />
    <x-stat-card :label="__('reports.average_hours')" :value="($t['average_hours'] ?? '—').($t['average_hours'] === null ? '' : ' h')" icon="timer" />
    <x-stat-card :label="__('reports.customer_updates')" :value="number_format($t['customer_updates'])" icon="message-circle" />
</div>

<section class="card">
    <h2 class="card-title">{{ __('reports.company_report') }}</h2>
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr>
            <th>{{ __('reports.company') }}</th><th>{{ __('reports.status') }}</th><th>{{ __('reports.open') }}</th><th>{{ __('reports.closed') }}</th>
            <th>{{ __('reports.average_hours') }}</th><th>{{ __('reports.recurrences') }}</th><th>{{ __('reports.customer_updates') }}</th>
        </tr></thead>
        <tbody>
        @forelse ($report['rows'] as $row)
            <tr>
                <td class="wrap-cell">{{ $row['name'] }}</td>
                <td>{{ $row['status']?->label() ?? '—' }}</td>
                <td class="tabular-nums">{{ number_format($row['open']) }}</td>
                <td class="tabular-nums">{{ number_format($row['closed']) }}</td>
                <td class="tabular-nums">{{ $row['average_hours'] === null ? '—' : $row['average_hours'].' h' }}</td>
                <td class="tabular-nums">{{ number_format($row['recurrences']) }}</td>
                <td class="tabular-nums">{{ number_format($row['customer_updates']) }}</td>
            </tr>
        @empty
            <x-empty-state :colspan="7" />
        @endforelse
        </tbody>
    </table></div>
</section>
@endsection
