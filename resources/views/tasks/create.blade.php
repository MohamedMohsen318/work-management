@extends('layouts.app')
@section('title', __('ui.tasks.create'))
@section('crumb', __('ui.tasks.create'))
@php($crumbs = [__('ui.nav.tasks'), __('ui.tasks.create')])
@section('content')
<x-page-header :title="__('ui.tasks.create')" :subtitle="__('ui.tasks.create_subtitle')" />
<form method="POST" action="{{ route('tasks.store') }}" enctype="multipart/form-data" class="grid lg:grid-cols-5 gap-4" novalidate
      x-data="{ checklist: @js(array_values((array) old('checklist', ['']))), links: @js(array_values((array) old('links', ['']))), files: [] }">
    @csrf
    <section class="card lg:col-span-3 space-y-4">
        <x-field name="title" :label="__('ui.common.title')" required><input id="title" name="title" value="{{ old('title') }}" class="input @error('title') input-error @enderror"></x-field>
        <x-field name="description" :label="__('ui.common.description')"><x-rich-editor name="description" :value="old('description')" :invalid="$errors->has('description')" rows="6" /></x-field>
        <x-field name="checklist" :label="__('ui.tasks.checklist')">
            <template x-for="(item, i) in checklist" :key="i"><div class="flex gap-2 mb-2"><input name="checklist[]" x-model="checklist[i]" class="input"><button type="button" class="p-2 border rounded-lg" @click="checklist.splice(i, 1)" aria-label="{{ __('ui.common.delete') }}">🗑</button></div></template>
            <button type="button" class="btn-outline text-xs" @click="checklist.push('')">+ {{ __('ui.tasks.add_item') }}</button>
        </x-field>
    </section>
    <section class="card lg:col-span-2 space-y-4">
        <div class="grid grid-cols-2 gap-3">
            <x-field name="priority" :label="__('ui.common.priority')" required><select id="priority" name="priority" class="input">@foreach ($priorities as $p)<option value="{{ $p->value }}" @selected(old('priority', 'medium') === $p->value)>{{ $p->label() }}</option>@endforeach</select></x-field>
            <x-field name="due_date" :label="__('ui.common.due_date')"><input id="due_date" type="date" name="due_date" value="{{ old('due_date') }}" min="{{ now()->toDateString() }}" class="input @error('due_date') input-error @enderror"></x-field>
        </div>
        <x-field name="team_id" :label="__('ui.common.team')" required><select id="team_id" name="team_id" class="input @error('team_id') input-error @enderror">@foreach ($teams as $t)<option value="{{ $t->id }}" @selected(old('team_id', $defaultTeam) == $t->id)>{{ $t->name }}</option>@endforeach</select></x-field>
        <x-field name="points" :label="__('task_planning.points.label')" :hint="__('task_planning.points.hint')"><input id="points" type="number" name="points" min="1" max="100" value="{{ old('points', 1) }}" class="input @error('points') input-error @enderror"></x-field>
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="is_draft" value="1" class="mt-1 accent-green-700" @checked(old('is_draft'))><span><b>{{ __('task_planning.draft.label') }}</b><span class="block text-xs text-gray-500">{{ __('task_planning.draft.hint') }}</span></span></label>
        @if ($canPlan)
        <x-field name="sprint_id" :label="__('ui.tasks.sprint_or_backlog')" :hint="__('ui.tasks.sprint_hint')"><select id="sprint_id" name="sprint_id" class="input"><option value="">{{ __('ui.nav.backlog') }}</option>@foreach ($sprints as $s)<option value="{{ $s->id }}" @selected(old('sprint_id') == $s->id)>{{ $s->name }} — {{ $s->team->name }}</option>@endforeach</select></x-field>
        @endif
        <x-field name="assignee_ids" :label="__('ui.common.assignees')"><x-multi-select name="assignee_ids" :options="$users->pluck('name', 'id')" :selected="old('assignee_ids', [])" /></x-field>
        <x-field name="links" :label="__('ui.tickets.links')">
            <template x-for="(l, i) in links" :key="i"><div class="flex gap-2 mb-2"><input name="links[]" x-model="links[i]" class="input" placeholder="https://"><button type="button" class="p-2 border rounded-lg" @click="links.splice(i, 1)" aria-label="{{ __('ui.common.delete') }}">🗑</button></div></template>
            <button type="button" class="btn-outline text-xs" @click="links.push('')">+ {{ __('ui.tickets.add_link') }}</button>
        </x-field>
        <x-field name="attachments" :label="__('ui.tickets.attachments')"><input type="file" name="attachments[]" multiple class="text-xs w-full" @change="files = [...$event.target.files]">@error('attachments.*')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</x-field>
    </section>
    <div class="lg:col-span-5 flex justify-end gap-2"><a href="{{ route('tasks.index') }}" class="btn-outline">{{ __('ui.common.cancel') }}</a><button class="btn-primary">{{ __('ui.tasks.create') }}</button></div>
</form>
@endsection
