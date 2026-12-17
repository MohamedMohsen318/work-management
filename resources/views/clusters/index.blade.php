@extends('layouts.app')
@section('title', __('clusters.title'))
@section('crumb', __('clusters.title'))
@php($crumbs = [__('clusters.title')])
@section('content')

<x-page-header :title="__('clusters.title')" :subtitle="__('clusters.index_subtitle')">
    @can('create', \App\Models\IssueCluster::class)
        <a href="{{ route('clusters.create') }}" class="btn-primary">
            <i data-lucide="plus" class="w-4 h-4"></i>{{ __('clusters.create') }}
        </a>
    @endcan
</x-page-header>

<form method="GET" action="{{ route('clusters.index') }}" class="flex flex-wrap items-center gap-2">
    <div class="relative flex-1 min-w-[220px]">
        <i data-lucide="search" class="w-4 h-4 absolute start-3 top-2.5 text-gray-400"></i>
        <input name="q" value="{{ $filters['q'] }}" class="input ps-9" placeholder="{{ __('clusters.search') }}">
    </div>
    <x-filter-select name="scope" :label="__('clusters.fields.scope')" :options="collect($scopes)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$filters['scope'] ?: null" />
    <x-filter-select name="status" :label="__('clusters.fields.status')" :options="collect($statuses)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$filters['status'] ?: null" />
    <button class="btn-primary">{{ __('ui.common.search') }}</button>
    @if (array_filter($filters))
        <a href="{{ route('clusters.index') }}" class="btn-outline"><i data-lucide="x" class="w-4 h-4"></i>{{ __('ui.common.clear') }}</a>
    @endif
</form>

<section class="card p-0">
    <div class="tbl-wrap">
        <table class="tbl">
            <thead>
                <tr>
                    <th>{{ __('clusters.fields.title') }}</th>
                    <th>{{ __('clusters.fields.scope') }}</th>
                    <th>{{ __('clusters.fields.company') }}</th>
                    <th>{{ __('clusters.fields.status') }}</th>
                    <th>{{ __('clusters.fields.occurrences') }}</th>
                    <th>{{ __('clusters.fields.last_seen') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            @forelse ($clusters as $cluster)
                <tr>
                    <td class="wrap-cell">
                        <a class="link" href="{{ route('clusters.show', $cluster) }}">{{ $cluster->title }}</a>
                        @if ($cluster->merged_into_cluster_id !== null)
                            <div class="text-xs text-gray-500">{{ __('clusters.fields.merged_into') }} #{{ $cluster->merged_into_cluster_id }}</div>
                        @endif
                    </td>
                    <td><x-badge :value="$cluster->scope" /></td>
                    <td>{{ $cluster->company?->name ?? __('clusters.fields.system_wide') }}</td>
                    <td><x-badge :value="$cluster->status" /></td>
                    <td>{{ $cluster->occurrences_count }}</td>
                    <td>{{ $cluster->last_seen_at?->format('Y-m-d') ?? __('clusters.none') }}</td>
                    <td class="text-end">
                        <a href="{{ route('clusters.show', $cluster) }}" class="btn-outline py-1 px-3 text-xs">{{ __('ui.common.view') }}</a>
                    </td>
                </tr>
            @empty
                <x-empty-state :colspan="7" />
            @endforelse
            </tbody>
        </table>
    </div>
</section>

{{ $clusters->links() }}
@endsection
