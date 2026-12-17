@extends('layouts.app')
@section('title', __('company.edit'))
@section('crumb', __('company.edit'))
@php($crumbs = [__('company.title'), __('company.edit')])
@section('content')
<x-page-header :title="$company->name" :subtitle="__('company.edit_subtitle')">
    <a href="{{ route('companies.index') }}" class="btn-outline"><i data-lucide="arrow-left" class="w-4 h-4"></i>{{ __('company.title') }}</a>
</x-page-header>

<div class="grid lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
        @can('update', $company)
        <section class="card p-5">
            <h2 class="card-title">{{ __('company.sections.details') }}</h2>
            <form method="POST" action="{{ route('companies.update', $company) }}" class="space-y-4" novalidate>
                @csrf
                @method('PUT')
                @include('companies._form', ['company' => $company])
                <div class="flex justify-end border-t pt-4"><button class="btn-primary">{{ __('ui.common.save') }}</button></div>
            </form>
        </section>
        @else
        <section class="card p-5">{{ $company->status->label() }}</section>
        @endcan

        <section class="card p-5">
            <h2 class="card-title">{{ __('company.sections.tickets') }}</h2>
            <p class="text-xs text-gray-500 mb-3">{{ __('company.sections.tickets_hint', ['count' => $ticketCount]) }}</p>
            <div class="tbl-wrap"><table class="tbl">
                <thead><tr><th>{{ __('ui.tickets.ref_title') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.common.team') }}</th></tr></thead>
                <tbody>
                @forelse ($tickets as $ticket)
                    <tr>
                        <td class="wrap-cell"><a class="link" href="{{ route('tickets.show', $ticket) }}">{{ $ticket->reference }}</a><div class="text-xs text-gray-600">{{ $ticket->title }}</div></td>
                        <td><x-badge :value="$ticket->status" /></td>
                        <td>{{ $ticket->team->name }}</td>
                    </tr>
                @empty
                    <x-empty-state :colspan="3" />
                @endforelse
                </tbody>
            </table></div>
        </section>
    </div>

    <aside class="space-y-4">
        @can('changeStatus', $company)
            <section class="card p-5">
                <h2 class="card-title">{{ __('company.sections.status') }}</h2>
                <form method="POST" action="{{ route('companies.status', $company) }}" class="flex items-end gap-2">
                    @csrf
                    @method('PATCH')
                    <x-field name="status" input-id="company-status-action" :label="__('company.fields.status')" class="flex-1">
                        <select id="company-status-action" name="status" class="input">
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}" @selected($company->status === $status)>{{ $status->label() }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <button class="btn-outline">{{ __('ui.common.save') }}</button>
                </form>
                <p class="text-xs text-gray-500 mt-2">{{ __('company.sections.status_hint') }}</p>
            </section>
        @endcan

        @can('merge', $company)
            <section class="card p-5">
                <h2 class="card-title">{{ __('company.sections.merge') }}</h2>
                <p class="text-xs text-gray-500 mb-2">{{ __('company.sections.merge_hint') }}</p>
                <form method="POST" action="{{ route('companies.merge', $company) }}" class="space-y-3"
                      data-confirm="{{ __('company.sections.merge_confirm') }}" onsubmit="return confirm(this.dataset.confirm)">
                    @csrf
                    <x-field name="into_company_id" :label="__('company.fields.merge_into')" required>
                        <select id="into_company_id" name="into_company_id" class="input @error('into_company_id') input-error @enderror">
                            <option value="">—</option>
                            @foreach ($targets as $target)
                                <option value="{{ $target->id }}" @selected((string) old('into_company_id') === (string) $target->id)>{{ $target->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <button class="btn-outline w-full">{{ __('company.sections.merge_action') }}</button>
                </form>
            </section>
        @endcan

        @can('delete', $company)
            <section class="card p-5">
                <h2 class="card-title">{{ __('company.sections.delete') }}</h2>
                <p class="text-xs text-gray-500 mb-2">{{ __('company.sections.delete_hint') }}</p>
                <form method="POST" action="{{ route('companies.destroy', $company) }}"
                      data-confirm="{{ __('company.sections.delete_confirm') }}" onsubmit="return confirm(this.dataset.confirm)">
                    @csrf
                    @method('DELETE')
                    <button class="btn-outline w-full border-red-300 text-red-700">{{ __('company.sections.delete_action') }}</button>
                </form>
            </section>
        @endcan

        <section class="card p-5">
            <h2 class="card-title">{{ __('company.sections.merges') }}</h2>
            <ul class="text-sm space-y-2">
                @forelse ($merges as $merge)
                    <li>{{ __('company.sections.merged_line', ['from' => $merge->from_name, 'into' => $merge->intoCompany?->name ?? '—', 'count' => $merge->tickets_moved, 'when' => $merge->merged_at?->translatedFormat('M j, Y, H:i') ?? '—']) }}</li>
                @empty
                    <li class="text-gray-500">{{ __('company.sections.no_merges') }}</li>
                @endforelse
            </ul>
        </section>
    </aside>
</div>
@endsection
