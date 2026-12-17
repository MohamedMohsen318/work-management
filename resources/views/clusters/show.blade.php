@extends('layouts.app')
@section('title', $cluster->title)
@section('crumb', $cluster->title)
@php($crumbs = [__('clusters.title'), $cluster->title])
@section('content')

<x-page-header :title="$cluster->title" :subtitle="__('clusters.index_subtitle')">
    @can('update', $cluster)
        <a href="{{ route('clusters.edit', $cluster) }}" class="btn-outline">
            <i data-lucide="pencil" class="w-4 h-4"></i>{{ __('ui.common.edit') }}
        </a>
    @endcan
    @can('close', $cluster)
        <form method="POST" action="{{ route('clusters.close', $cluster) }}" class="flex items-center gap-2">
            @csrf
            <select name="status" class="input py-1.5">
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected($cluster->status === $status)>{{ $status->label() }}</option>
                @endforeach
            </select>
            <button class="btn-primary">{{ __('clusters.close') }}</button>
        </form>
    @endcan
</x-page-header>

@if ($cluster->merged_into_cluster_id !== null)
    <div class="card p-3 text-sm text-amber-800 bg-amber-50">
        {{ __('clusters.merged_notice') }}
        @can('viewAny', \App\Models\IssueCluster::class)
            <a class="link" href="{{ route('clusters.show', $cluster->merged_into_cluster_id) }}">#{{ $cluster->merged_into_cluster_id }}</a>
        @endcan
    </div>
@endif

<section class="card text-sm">
    <dl class="grid sm:grid-cols-2 gap-3">
        <div class="flex gap-2">
            <dt class="w-32 font-semibold">{{ __('clusters.fields.scope') }}</dt>
            <dd><x-badge :value="$cluster->scope" /></dd>
        </div>
        <div class="flex gap-2">
            <dt class="w-32 font-semibold">{{ __('clusters.fields.company') }}</dt>
            <dd>{{ $cluster->company?->name ?? __('clusters.fields.system_wide') }}</dd>
        </div>
        <div class="flex gap-2">
            <dt class="w-32 font-semibold">{{ __('clusters.fields.status') }}</dt>
            <dd><x-badge :value="$cluster->status" /></dd>
        </div>
        <div class="flex gap-2">
            <dt class="w-32 font-semibold">{{ __('clusters.fields.occurrences') }}</dt>
            <dd>{{ $cluster->occurrences_count }}</dd>
        </div>
        <div class="flex gap-2">
            <dt class="w-32 font-semibold">{{ __('clusters.fields.first_seen') }}</dt>
            <dd>{{ $cluster->first_seen_at?->format('Y-m-d') ?? __('clusters.none') }}</dd>
        </div>
        <div class="flex gap-2">
            <dt class="w-32 font-semibold">{{ __('clusters.fields.last_seen') }}</dt>
            <dd>{{ $cluster->last_seen_at?->format('Y-m-d') ?? __('clusters.none') }}</dd>
        </div>
        <div class="flex gap-2 sm:col-span-2">
            <dt class="w-32 font-semibold">{{ __('clusters.fields.root_cause') }}</dt>
            <dd class="whitespace-pre-line">{{ $cluster->root_cause ?? __('clusters.fields.no_root_cause') }}</dd>
        </div>
    </dl>
</section>

<section class="card p-0">
    <h2 class="card-title px-4 pt-4">{{ __('clusters.tickets_title') }} ({{ $cluster->occurrences_count }})</h2>
    <div class="tbl-wrap">
        <table class="tbl text-xs">
            <thead>
                <tr>
                    <th>{{ __('clusters.fields.occurrence') }}</th>
                    <th>{{ __('clusters.fields.ticket') }}</th>
                    <th>{{ __('clusters.fields.company') }}</th>
                    <th>{{ __('clusters.fields.status') }}</th>
                    <th>{{ __('clusters.fields.created') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            @forelse ($tickets as $ticket)
                <tr>
                    <td>{{ $ticket->occurrence_number }}</td>
                    <td class="wrap-cell"><a class="link" href="{{ route('tickets.show', $ticket) }}">{{ $ticket->reference }}</a> {{ $ticket->title }}</td>
                    <td>{{ $ticket->company?->name ?? __('clusters.fields.system_wide') }}</td>
                    <td><x-badge :value="$ticket->status" /></td>
                    <td>{{ $ticket->created_at?->format('Y-m-d') }}</td>
                    <td class="text-end">
                        @can('attach', $cluster)
                            <form method="POST" action="{{ route('clusters.detach', [$cluster, $ticket]) }}">
                                @csrf
                                @method('DELETE')
                                <button class="btn-outline py-1 px-3 text-xs">{{ __('clusters.detach') }}</button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @empty
                <x-empty-state :colspan="6" />
            @endforelse
            </tbody>
        </table>
    </div>
</section>

{{ $tickets->links() }}

@can('attach', $cluster)
    <section class="card text-sm">
        <h2 class="card-title">{{ __('clusters.attach_title') }}</h2>
        <p class="text-xs text-gray-500 mb-3">{{ __('clusters.attach_hint') }}</p>
        <form method="POST" action="{{ route('clusters.attach', $cluster) }}" class="flex flex-wrap items-end gap-2" novalidate>
            @csrf
            <x-field name="reference" :label="__('clusters.fields.ticket')" required>
                <input name="reference" id="reference" value="{{ old('reference') }}" class="input @error('reference') input-error @enderror" placeholder="TKT-1001">
            </x-field>
            <button class="btn-primary">{{ __('clusters.attach_title') }}</button>
        </form>
    </section>
@endcan
@endsection
