@extends('layouts.app')
@section('title', __('reports.handoff_report'))
@section('crumb', __('reports.handoff_report'))
@section('content')
<x-page-header :title="__('reports.handoff_report')" :subtitle="__('reports.handoff_report_subtitle')" />
@include('reports._filters', ['route' => 'reports.handoffs', 'fields' => ['date', 'team', 'kind']])

<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
    <x-stat-card :label="__('reports.tickets_in_period')" :value="number_format($report['tickets'])" icon="ticket" />
    <x-stat-card :label="__('enums.workflow_owner.tech')" :value="$report['by_owner']['tech'].' h'" icon="laptop" />
    <x-stat-card :label="__('enums.workflow_owner.operations')" :value="$report['by_owner']['operations'].' h'" icon="settings" />
    <x-stat-card :label="__('enums.workflow_owner.customer')" :value="$report['by_owner']['customer'].' h'" icon="users" />
</div>

<section class="card">
    <h2 class="card-title">{{ __('reports.by_team') }}</h2>
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>{{ __('ui.common.team') }}</th><th>{{ __('reports.total_hours') }}</th></tr></thead>
        <tbody>
        @forelse ($report['by_team'] as $row)
            <tr><td>{{ $row['name'] }}</td><td class="tabular-nums">{{ $row['hours'] }} h</td></tr>
        @empty
            <x-empty-state :colspan="2" />
        @endforelse
        </tbody>
    </table></div>
</section>

<section class="card">
    <h2 class="card-title">{{ __('reports.owner') }}</h2>
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>{{ __('reports.ticket_id') }}</th><th>{{ __('ui.common.title') }}</th><th>{{ __('ui.common.team') }}</th><th>{{ __('enums.workflow_owner.tech') }}</th><th>{{ __('enums.workflow_owner.operations') }}</th><th>{{ __('enums.workflow_owner.customer') }}</th></tr></thead>
        <tbody>
        @forelse ($report['rows'] as $row)
            <tr>
                <td>{{ $row['reference'] }}</td><td class="wrap-cell">{{ $row['title'] }}</td><td>{{ $row['team'] ?? '—' }}</td>
                <td class="tabular-nums">{{ $row['owners']['tech'] }} h</td>
                <td class="tabular-nums">{{ $row['owners']['operations'] }} h</td>
                <td class="tabular-nums">{{ $row['owners']['customer'] }} h</td>
            </tr>
        @empty
            <x-empty-state :colspan="6" />
        @endforelse
        </tbody>
    </table></div>
</section>
@endsection
