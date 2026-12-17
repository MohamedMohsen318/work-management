@extends('layouts.app')
@section('title', __('company.title'))
@section('crumb', __('company.title'))
@section('content')
<x-page-header :title="__('company.title')" :subtitle="__('company.index_subtitle')">
    @can('create', \App\Models\Company::class)
        <a href="{{ route('companies.create') }}" class="btn-primary"><i data-lucide="plus" class="w-4 h-4"></i>{{ __('company.create') }}</a>
    @endcan
</x-page-header>

<form method="GET" action="{{ route('companies.index') }}" class="flex flex-wrap items-center gap-2">
    <div class="relative flex-1 min-w-[220px]">
        <i data-lucide="search" class="w-4 h-4 absolute start-3 top-2.5 text-gray-400"></i>
        <input name="q" value="{{ $filters['q'] ?? '' }}" class="input ps-9" placeholder="{{ __('company.search') }}">
    </div>
    <x-filter-select name="status" :label="__('company.fields.status')" :options="collect($statuses)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$filters['status'] ?? null" />
    <button class="btn-primary">{{ __('ui.common.search') }}</button>
    @if ($filters)<a href="{{ route('companies.index') }}" class="btn-outline"><i data-lucide="x" class="w-4 h-4"></i>{{ __('ui.common.clear') }}</a>@endif
</form>

<section class="card p-0"><div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>{{ __('company.fields.name') }}</th><th>{{ __('company.fields.contact_name') }}</th><th>{{ __('company.fields.contact_email') }}</th><th>{{ __('company.fields.status') }}</th><th>{{ __('company.columns.tickets') }}</th><th></th></tr></thead>
    <tbody>
    @forelse ($companies as $company)
        <tr>
            <td class="wrap-cell"><a class="link" href="{{ route('companies.edit', $company) }}">{{ $company->name }}</a><div class="text-xs text-gray-500">{{ $company->slug }}</div></td>
            <td>{{ $company->contact_name ?? '—' }}</td>
            <td>{{ $company->contact_email ?? '—' }}</td>
            <td><x-badge :value="$company->status" /></td>
            <td>{{ $company->tickets_count }}</td>
            <td class="text-end"><a href="{{ route('companies.edit', $company) }}" class="btn-outline py-1 px-3 text-xs">{{ __('ui.common.view') }}</a></td>
        </tr>
    @empty
        <x-empty-state :colspan="6" />
    @endforelse
    </tbody>
</table></div></section>
{{ $companies->links() }}
@endsection
