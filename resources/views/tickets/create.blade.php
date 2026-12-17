@extends('layouts.app')
@section('title', __('ui.tickets.create'))
@section('crumb', __('ui.tickets.create'))
@php($crumbs = [__('ui.nav.tickets'), __('ui.tickets.create')])
@section('content')
<x-page-header :title="__('ui.tickets.create')" :subtitle="__('ui.tickets.create_subtitle')" />
<form method="POST" action="{{ route('tickets.store') }}" enctype="multipart/form-data" class="grid lg:grid-cols-5 gap-4" novalidate
      x-data="{ links: @js(array_values((array) old('links', ['']))), needsTech: @js((bool) old('needs_tech', false)), files: [] }">
    @csrf
    <section class="card lg:col-span-3 space-y-4">
        <x-field name="title" :label="__('ui.common.title')" required><input id="title" name="title" value="{{ old('title') }}" class="input @error('title') input-error @enderror"></x-field>
        @include('tickets._company-field', ['value' => old('company_id'), 'reporter' => old('reporter_name'), 'companies' => $companies])
        <x-field name="description" :label="__('ui.common.description')" required><x-rich-editor name="description" :value="old('description')" :invalid="$errors->has('description')" rows="9" /></x-field>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field name="team_id" :label="__('ui.common.team')" required><select id="team_id" name="team_id" class="input @error('team_id') input-error @enderror"><option value="">—</option>@foreach ($teams as $team)<option value="{{ $team->id }}" @selected(old('team_id', auth()->user()->team_id) == $team->id)>{{ $team->name }}</option>@endforeach</select></x-field>
            <x-field name="category" :label="__('ui.common.category')" required><select id="category" name="category" class="input @error('category') input-error @enderror"><option value="">—</option>@foreach ($categories as $c)<option value="{{ $c->value }}" @selected(old('category') === $c->value)>{{ $c->label() }}</option>@endforeach</select></x-field>
            <x-field name="priority" :label="__('ui.common.priority')" required><select id="priority" name="priority" class="input @error('priority') input-error @enderror">@foreach ($priorities as $p)<option value="{{ $p->value }}" @selected(old('priority', 'medium') === $p->value)>{{ $p->label() }}</option>@endforeach</select></x-field>
            <x-field name="due_date" :label="__('ui.common.due_date')" required><input id="due_date" type="date" name="due_date" value="{{ old('due_date', now()->addDays(3)->toDateString()) }}" min="{{ now()->toDateString() }}" class="input @error('due_date') input-error @enderror"></x-field>
        </div>
<div class="grid sm:grid-cols-2 gap-4">
            <x-field name="context.source" :label="__('ui.tickets.context_source')"><input name="context[source]" value="{{ old('context.source') }}" class="input @error('context.source') input-error @enderror"></x-field>
            <x-field name="context.affected_parties" :label="__('ui.tickets.context_affected')"><input name="context[affected_parties]" value="{{ old('context.affected_parties') }}" class="input @error('context.affected_parties') input-error @enderror"></x-field>
        </div>
        <x-field name="context.impact" :label="__('ui.tickets.context_impact')"><textarea name="context[impact]" rows="3" class="input @error('context.impact') input-error @enderror">{{ old('context.impact') }}</textarea></x-field>
    </section>

    <section class="card lg:col-span-2 space-y-4">
        <x-field name="assignee_ids" :label="__('ui.common.assignees')" required>
            <x-multi-select name="assignee_ids" :options="$users->pluck('name', 'id')" :selected="old('assignee_ids', [])" :invalid="$errors->has('assignee_ids')" />
        </x-field>
        <div class="flex items-center justify-between">
            <span class="label mb-0">{{ __('ui.tickets.needs_tech') }}</span>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="hidden" name="needs_tech" :value="needsTech ? 1 : 0">
                <button type="button" role="switch" :aria-checked="needsTech" @click="needsTech = !needsTech" :class="needsTech ? 'bg-green-700' : 'bg-gray-300'" class="relative w-12 h-6 rounded-full transition"><span :class="needsTech ? 'ltr:translate-x-6 rtl:-translate-x-6' : 'translate-x-0.5'" class="absolute top-0.5 start-0 w-5 h-5 rounded-full bg-white transition"></span></button>
                <span class="font-semibold text-sm" x-text="needsTech ? @js(__('ui.common.yes')) : @js(__('ui.common.no'))"></span>
            </label>
        </div>
        <x-field name="links" :label="__('ui.tickets.links')">
            <template x-for="(l, i) in links" :key="i"><div class="flex items-center gap-2 mb-2"><input name="links[]" x-model="links[i]" class="input" placeholder="https://"><button type="button" class="p-2 border rounded-lg" @click="links.splice(i, 1)" aria-label="Remove">🗑</button></div></template>
            <button type="button" @click="links.push('')" class="btn-outline text-xs border-green-600">+ {{ __('ui.tickets.add_link') }}</button>
            @error('links.*')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </x-field>
        <x-field name="attachments" :label="__('ui.tickets.attachments')">
            <label class="block rounded-xl border-2 border-dashed border-gray-300 p-4 text-center text-sm cursor-pointer hover:bg-gray-50">
                <span class="font-medium">{{ __('ui.tickets.drop_files') }}</span><div class="text-xs text-gray-500 mt-1">{{ __('ui.tickets.file_limits') }}</div>
                <input type="file" name="attachments[]" multiple class="sr-only" @change="files = [...$event.target.files]">
            </label>
            <template x-for="f in files" :key="f.name"><div class="mt-2 flex items-center justify-between rounded-lg border px-3 py-2 text-sm"><span x-text="f.name"></span><span class="text-gray-500 text-xs" x-text="Math.ceil(f.size / 1024) + ' KB'"></span></div></template>
            @error('attachments.*')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </x-field>
        <x-field name="follower_ids" :label="__('ui.tickets.followers')">
            <x-multi-select name="follower_ids" :options="$followerUsers->pluck('name', 'id')" :selected="old('follower_ids', [])" />
        </x-field>
    </section>

    <div class="lg:col-span-5 flex flex-wrap items-center gap-4 justify-between">
        <div class="flex-1 min-w-[260px] rounded-xl border border-green-200 bg-brand-50 p-4 text-sm"><b class="text-brand-900">{{ __('ui.tickets.payload_title') }}</b><p>{{ __('ui.tickets.payload_text') }}</p></div>
        <div class="flex gap-2"><a href="{{ route('tickets.index') }}" class="btn-outline">{{ __('ui.common.cancel') }}</a><button name="draft" value="1" class="btn-outline" data-save-draft>{{ __('ticket_drafts.actions.save_draft') }}</button><button class="btn-primary">{{ __('ui.tickets.create') }}</button></div>
    </div>
</form>
@endsection
