@extends('layouts.app')
@section('title', __('ui.nav.tickets'))
@section('crumb', __('ui.nav.tickets'))
@section('content')
<x-page-header :title="__('ui.nav.tickets')">
    @if (\Illuminate\Support\Facades\Route::has('tickets.workload'))<a href="{{ route('tickets.workload') }}" class="btn-outline"><i data-lucide="users" class="w-4 h-4"></i>{{ __('ticket_insights.nav.workload') }}</a>@endif
    @can('create', \App\Models\Ticket::class)<a href="{{ route('tickets.create') }}" class="btn-primary"><i data-lucide="plus" class="w-4 h-4"></i>{{ __('ui.tickets.create') }}</a>@endcan
</x-page-header>

<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <x-stat-card :label="__('ui.tickets.open')" :value="$stats['open']['value']" :delta="$stats['open']['delta']" lower-is-better icon="ticket" :hint="__('ui.common.vs_7_days')" />
    <x-stat-card :label="__('ui.tickets.resolved')" :value="$stats['resolved']['value']" :delta="$stats['resolved']['delta']" icon="circle-check" :hint="__('ui.common.vs_7_days')" />
    <x-stat-card :label="__('ui.tickets.waiting')" :value="$stats['waiting']['value']" :delta="$stats['waiting']['delta']" lower-is-better icon="clock" :hint="__('ui.common.vs_7_days')" />
    <x-stat-card :label="__('ui.overview.overdue')" :value="$stats['overdue']['value']" :delta="$stats['overdue']['delta']" lower-is-better icon="alert-triangle" :hint="__('ui.common.vs_7_days')" />
</div>

@php
    $tabQuery = request()->except(['page', 'type']);
    $activeType = $filters['type'] ?? '';
    $typeTabs = [
        'all' => ['type' => '', 'label' => __('ticket_list.tabs.all')],
        'technical' => ['type' => 'technical', 'label' => __('ticket_list.tabs.technical')],
        'operations' => ['type' => 'operations', 'label' => __('ticket_list.tabs.operations')],
    ];
@endphp
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4" data-status-cards>
    <a href="{{ route('tickets.index', ['status' => 'draft']) }}" class="card p-4 flex items-center justify-between" data-card="draft"><span><span class="block text-sm font-medium">{{ __('ticket_drafts.cards.draft') }}</span><span class="block text-xs text-gray-500">{{ __('ticket_drafts.cards.draft_hint') }}</span></span><span class="text-2xl font-bold text-brand-900" data-card-count="draft">{{ $statusCards['draft'] }}</span></a>
    <a href="{{ route('tickets.index', ['status' => 'archived']) }}" class="card p-4 flex items-center justify-between" data-card="archived"><span><span class="block text-sm font-medium">{{ __('ticket_drafts.cards.archived') }}</span><span class="block text-xs text-gray-500">{{ __('ticket_drafts.cards.archived_hint') }}</span></span><span class="text-2xl font-bold text-brand-900" data-card-count="archived">{{ $statusCards['archived'] }}</span></a>
</div>

<nav class="flex flex-wrap gap-2 border-b" aria-label="{{ __('ticket_list.tabs.label') }}" data-type-tabs>
    @foreach ($typeTabs as $key => $tab)
        <a href="{{ route('tickets.index', $tab['type'] === '' ? $tabQuery : $tabQuery + ['type' => $tab['type']]) }}" data-type-tab="{{ $key }}" @if ($activeType === $tab['type']) aria-current="page" @endif
           class="px-3 py-2 text-sm {{ $activeType === $tab['type'] ? 'border-b-2 border-green-700 font-semibold text-brand-900' : 'text-gray-600' }}">
            {{ $tab['label'] }} <span class="ms-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs" data-type-count="{{ $key }}">{{ $typeCounts[$key] }}</span>
        </a>
    @endforeach
</nav>

<form method="GET" action="{{ route('tickets.index') }}" class="flex flex-wrap items-center gap-2">
    <div class="relative flex-1 min-w-[220px]"><i data-lucide="search" class="w-4 h-4 absolute start-3 top-2.5 text-gray-400"></i><input name="q" value="{{ $filters['q'] ?? '' }}" class="input ps-9" placeholder="{{ __('ui.tickets.search') }}"></div>
    <x-filter-select name="team_id" :label="__('ui.common.team')" :options="$teams->pluck('name', 'id')" :value="$filters['team_id'] ?? null" />
    <x-filter-select name="category" :label="__('ui.common.category')" :options="\App\Enums\TicketCategory::options()" :value="$filters['category'] ?? null" />
    <x-filter-select name="priority" :label="__('ui.common.priority')" :options="\App\Enums\Priority::options()" :value="$filters['priority'] ?? null" />
    <x-filter-select name="status" :label="__('ui.common.status')" :options="\App\Enums\TicketStatus::options()" :value="$filters['status'] ?? null" />
    <x-filter-select name="assignee_id" :label="__('ui.common.assignee')" :options="$users->pluck('name', 'id')" :value="$filters['assignee_id'] ?? null" />
    @if (auth()->user()->can('viewAny', \App\Models\Company::class))
    <input name="company" value="{{ $filters['company'] ?? '' }}" list="company-filter-options" autocomplete="off" class="input" style="max-width: 11rem" placeholder="{{ __('ticket_list.company') }}" aria-label="{{ __('ticket_list.company') }}">
    <datalist id="company-filter-options"><option value="__none__" label="{{ __('company.general') }}"></option>@foreach ($companies as $company)<option value="{{ $company->name }}">{{ $company->name }}</option>@endforeach</datalist>
    @endif
    @if (! empty($filters['type']))<input type="hidden" name="type" value="{{ $filters['type'] }}">@endif
    <button class="btn-primary">{{ __('ui.common.search') }}</button>
    @if ($filters)<a href="{{ route('tickets.index') }}" class="btn-outline"><i data-lucide="x" class="w-4 h-4"></i>{{ __('ui.common.clear') }}</a>@endif
</form>

<section class="card p-0"><div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>{{ __('ui.tickets.ref_title') }}</th><th>{{ __('ui.common.team') }}</th><th>{{ __('ui.common.category') }}</th><th>{{ __('ui.common.priority') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.common.assignees') }}</th><th>{{ __('ui.tickets.followers') }}</th><th>{{ __('ui.common.due_date') }}</th><th>{{ __('ui.common.updated') }}</th></tr></thead>
    <tbody>
    @forelse ($tickets as $ticket)
        <tr>
            <td class="wrap-cell"><a class="link" href="{{ route('tickets.show', $ticket) }}">{{ $ticket->reference }}</a><div class="text-xs text-gray-600">{{ $ticket->title }}</div>@if (auth()->user()->can('viewAny', \App\Models\Company::class))<div class="text-xs {{ $ticket->company ? 'text-gray-500' : 'text-gray-400' }}" data-company>{{ $ticket->company?->name ?? __('company.general') }}</div>@endif</td>
            <td>{{ $ticket->team->name }}</td>
            <td>{{ $ticket->category->label() }}</td>
            <td><x-badge :value="$ticket->priority" icon /></td>
            <td>
                @can('changeStatus', $ticket)
                    @if ($ticket->status->allowedTransitions() !== [])
                    <form method="POST" action="{{ route('tickets.status', $ticket) }}">@csrf @method('PATCH')
                        <select name="status" onchange="this.form.submit()" class="rounded-lg border px-2 py-1 text-xs font-medium bg-white" aria-label="{{ __('ui.common.status') }}">
                            <option value="{{ $ticket->status->value }}" selected>{{ $ticket->status->label() }}</option>
                            @foreach ($ticket->status->allowedTransitions() as $next)<option value="{{ $next->value }}">{{ $next->label() }}</option>@endforeach
                        </select>
                    </form>
                    @else<x-badge :value="$ticket->status" />@endif
                @else<x-badge :value="$ticket->status" />@endcan
            </td>
            <td><x-avatars :users="$ticket->assignees" /></td>
            <td><span class="inline-flex items-center gap-1.5"><i data-lucide="users" class="w-4 h-4 text-gray-500"></i>{{ $ticket->followers_count }}</span></td>
            @php($deadline = $ticket->status->isOpen() ? \App\Services\Tech\Tickets\TicketInsightService::classify($ticket->due_date) : null)
            <td class="{{ $deadline === 'overdue' ? 'text-red-600' : '' }}"><x-tickets.countdown :ticket="$ticket" class="block text-xs font-medium" />{{ $ticket->due_date?->translatedFormat('M d, Y') ?? '—' }}</td>
            <td class="text-xs">{{ $ticket->updated_at->translatedFormat('M j, Y, H:i') }}</td>
        </tr>
    @empty
        <x-empty-state :colspan="9" />
    @endforelse
    </tbody>
</table></div></section>
{{ $tickets->links() }}
@endsection
