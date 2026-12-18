@extends('layouts.app')
@section('title', __('ticket_insights.workload.title'))
@section('crumb', __('ticket_insights.workload.title'))
@section('content')
<x-page-header :title="__('ticket_insights.workload.title')" :subtitle="__('ticket_insights.workload.intro')">
    <a href="{{ route('tickets.index') }}" class="btn-outline"><i data-lucide="ticket" class="w-4 h-4"></i>{{ __('ui.nav.tickets') }}</a>
</x-page-header>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <x-tickets.open-card />
    <div class="lg:col-span-2"><x-tickets.health-card /></div>
</div>

<section class="card p-0" data-workload-table><div class="tbl-wrap"><table class="tbl">
    <thead><tr>
        <th>{{ __('ticket_insights.workload.assignee') }}</th>
        <th>{{ __('ticket_insights.workload.open') }}</th>
        <th>{{ __('ticket_insights.workload.in_progress') }}</th>
        <th>{{ __('ticket_insights.workload.waiting') }}</th>
        <th>{{ __('ticket_insights.workload.soon') }}</th>
        <th>{{ __('ticket_insights.workload.overdue') }}</th>
    </tr></thead>
    <tbody>
    @foreach ($workload['rows'] as $row)
        <tr data-assignee-row="{{ $row['user_id'] }}">
            <td class="font-medium">{{ $row['name'] }}</td>
            <td>{{ $row['open'] }}</td>
            <td>{{ $row['in_progress'] }}</td>
            <td>{{ $row['waiting'] }}</td>
            <td>{{ $row['soon'] }}</td>
            <td class="{{ $row['overdue'] > 0 ? 'text-red-600 font-semibold' : '' }}">{{ $row['overdue'] }}</td>
        </tr>
    @endforeach
    <tr data-assignee-row="unassigned" class="bg-gray-50">
        <td class="font-medium">{{ __('ticket_insights.workload.unassigned') }}</td>
        <td>{{ $workload['unassigned'] }}</td>
        <td colspan="4"></td>
    </tr>
    </tbody>
</table></div></section>
<p class="text-xs text-gray-500">{{ __('ticket_insights.workload.legend', ['days' => \App\Services\Tech\Tickets\TicketInsightService::SOON_DAYS]) }}</p>
@endsection
