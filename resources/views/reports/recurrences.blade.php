@extends('layouts.app')
@section('title', __('reports.recurrence_report'))
@section('crumb', __('reports.recurrence_report'))
@section('content')
<x-page-header :title="__('reports.recurrence_report')" :subtitle="__('reports.recurrence_report_subtitle')" />
@include('reports._filters', ['route' => 'reports.recurrences', 'fields' => ['date', 'team']])

<section class="card">
    <h2 class="card-title">{{ __('reports.system_wide') }}</h2>
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>{{ __('reports.cluster') }}</th><th>{{ __('reports.occurrences') }}</th><th>{{ __('reports.open_tickets') }}</th><th>{{ __('reports.companies') }}</th><th>{{ __('reports.first_seen') }}</th><th>{{ __('reports.last_seen') }}</th><th>{{ __('reports.linked_tickets') }}</th></tr></thead>
        <tbody>
        @forelse ($report['system'] as $row)
            <tr>
                <td class="wrap-cell">{{ $row['title'] }}</td>
                <td class="tabular-nums">{{ number_format($row['occurrences']) }}</td>
                <td class="tabular-nums">{{ number_format($row['open_tickets']) }}</td>
                <td class="tabular-nums">{{ number_format($row['companies']) }}</td>
                <td>{{ $row['first_seen_at']?->format('Y-m-d') ?? '—' }}</td>
                <td>{{ $row['last_seen_at']?->format('Y-m-d') ?? '—' }}</td>
                <td class="wrap-cell">{{ implode(', ', $row['tickets']) }}</td>
            </tr>
        @empty
            <x-empty-state :colspan="7" />
        @endforelse
        </tbody>
    </table></div>
</section>

@foreach ($report['by_company'] as $group)
    <section class="card">
        <h2 class="card-title">{{ $group['company'] ?? __('company.general') }}</h2>
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>{{ __('reports.cluster') }}</th><th>{{ __('reports.occurrences') }}</th><th>{{ __('reports.open_tickets') }}</th><th>{{ __('reports.last_seen') }}</th><th>{{ __('reports.linked_tickets') }}</th></tr></thead>
            <tbody>
            @foreach ($group['clusters'] as $row)
                <tr>
                    <td class="wrap-cell">{{ $row['title'] }}</td>
                    <td class="tabular-nums">{{ number_format($row['occurrences']) }}</td>
                    <td class="tabular-nums">{{ number_format($row['open_tickets']) }}</td>
                    <td>{{ $row['last_seen_at']?->format('Y-m-d') ?? '—' }}</td>
                    <td class="wrap-cell">{{ implode(', ', $row['tickets']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </section>
@endforeach
@endsection
