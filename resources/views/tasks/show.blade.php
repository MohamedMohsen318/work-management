@extends('layouts.app')
@section('title', $task->reference)
@section('crumb', $task->reference)
@php($crumbs = [__('ui.nav.tasks'), $task->reference])
@section('content')
@php($done = $task->checklistItems->where('is_done', true)->count())
@php($total = $task->checklistItems->count())
<div class="flex flex-wrap items-center justify-between gap-3">
    <h1 class="flex items-center gap-3 text-2xl md:text-3xl font-bold text-brand-900"><span class="rounded-xl bg-lime-soft px-3 py-1 text-sm font-semibold">{{ $task->reference }}</span>{{ $task->title }}</h1>
    <div class="flex flex-wrap gap-2" x-data>
        @can('remind', $task)<button type="button" class="btn-outline" @click="$dispatch('open-modal', 'remind')"><i data-lucide="bell" class="w-4 h-4"></i>{{ __('ui.tickets.remind') }}</button>@endcan
        @can('complete', $task)
            @if ($task->status->isOpen())<form method="POST" action="{{ route('tasks.complete', $task) }}">@csrf<button class="btn-primary"><i data-lucide="check" class="w-4 h-4"></i>{{ __('ui.tasks.mark_complete') }}</button></form>@endif
        @endcan
        @can('delete', $task)<form method="POST" action="{{ route('tasks.destroy', $task) }}" onsubmit="return confirm(@js(__('ui.common.confirm_delete')))">@csrf @method('DELETE')<button class="btn-danger">{{ __('ui.common.delete') }}</button></form>@endcan
    </div>
</div>

<div class="grid lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4 min-w-0">
        <section class="card"><h2 class="card-title">{{ __('ui.common.description') }}</h2><x-rich-text class="text-sm" :value="$task->description" /></section>

        <section class="card flex flex-wrap items-center gap-x-4 gap-y-1 text-sm"><i data-lucide="rocket" class="w-5 h-5"></i>
            @if ($task->sprint)
                <div><b>{{ __('ui.nav.sprints') }}</b><div class="flex flex-wrap items-center gap-2"><a class="link" href="{{ route('sprints.show', $task->sprint) }}">{{ $task->sprint->name }}</a><x-badge :value="$task->sprint->status" /></div>
                    <div class="text-xs text-gray-600 flex flex-wrap gap-x-4"><span class="flex items-center gap-1"><i data-lucide="calendar" class="w-3.5 h-3.5"></i>{{ $task->sprint->start_date->translatedFormat('M j') }} – {{ $task->sprint->end_date->translatedFormat('M j, Y') }}</span><span class="flex items-center gap-1"><i data-lucide="target" class="w-3.5 h-3.5"></i>{{ $task->sprint->goal }}</span></div></div>
            @else
                <span>{{ __('ui.tasks.in_backlog') }}</span>
            @endif
        </section>

        <section class="card">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3"><h2 class="card-title mb-0">{{ __('ui.tasks.checklist') }} ({{ $done }} / {{ $total }})</h2>
                <div class="flex items-center gap-2 text-sm">{{ __('ui.sprints.progress') }}: <b>{{ $task->checklistPercent() }}%</b><x-progress :value="$task->checklistPercent()" :label="false" w="w-40" tone="bg-green-700" /></div></div>
            <ul class="space-y-2">
                @foreach ($task->checklistItems as $item)
                    <li class="flex items-center gap-2">
                        <form method="POST" action="{{ route('checklist.update', $item) }}" class="flex items-center gap-2 flex-1">@csrf @method('PATCH')
                            <input type="hidden" name="is_done" value="0">
                            <input type="checkbox" name="is_done" value="1" class="accent-green-700 w-4 h-4" @checked($item->is_done) @disabled(! $canEdit) onchange="this.form.submit()">
                            <span class="text-sm {{ $item->is_done ? 'line-through text-gray-500' : '' }}">{{ $item->title }}</span>
                        </form>
                        @if ($canEdit)<form method="POST" action="{{ route('checklist.destroy', $item) }}">@csrf @method('DELETE')<button class="p-1 text-gray-400 hover:text-red-600" aria-label="{{ __('ui.common.delete') }}"><i data-lucide="trash-2" class="w-4 h-4"></i></button></form>@endif
                    </li>
                @endforeach
            </ul>
            @if ($canEdit)
                <form method="POST" action="{{ route('tasks.checklist.store', $task) }}" class="mt-3 flex gap-2" novalidate>@csrf
                    <div class="flex-1"><input name="title" class="input py-1.5 @error('title') input-error @enderror" placeholder="{{ __('ui.tasks.add_item') }}">@error('title')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                    <button class="btn-outline text-xs">+ {{ __('ui.tasks.add_item') }}</button>
                </form>
            @endif
        </section>

        <div class="grid sm:grid-cols-2 gap-4">
            <section class="card text-sm"><h2 class="card-title">{{ __('ui.tickets.links') }} ({{ $task->links->count() }})</h2>
                @foreach ($task->links as $link)<div class="flex items-center justify-between rounded-lg border px-3 py-1.5 mb-1.5"><a class="text-blue-700 truncate" href="{{ $link->url }}" target="_blank" rel="noopener noreferrer">{{ $link->title }}</a>@if ($canEdit)<form method="POST" action="{{ route('links.destroy', $link) }}">@csrf @method('DELETE')<button class="text-gray-400 hover:text-red-600"><i data-lucide="trash-2" class="w-4 h-4"></i></button></form>@endif</div>@endforeach
                @if ($canEdit)<form method="POST" action="{{ route('tasks.links.store', $task) }}" class="flex gap-2 mt-2" novalidate>@csrf<input name="url" placeholder="https://" class="input text-xs"><button class="btn-outline text-xs">+</button></form>@error('url')<p class="text-xs text-red-600">{{ $message }}</p>@enderror @endif
            </section>
            <section class="card text-sm"><h2 class="card-title">{{ __('ui.tickets.attachments') }} ({{ $task->attachments->count() }})</h2>
                @foreach ($task->attachments as $file)<div class="flex items-center justify-between rounded-lg border px-3 py-1.5 mb-1.5"><div class="min-w-0"><a class="link text-xs truncate block" href="{{ route('attachments.download', $file) }}">{{ $file->original_name }}</a><div class="text-[11px] text-gray-500">{{ $file->humanSize() }} · {{ $file->created_at->translatedFormat('M j, H:i') }}</div></div>@can('delete', $file)<form method="POST" action="{{ route('attachments.destroy', $file) }}">@csrf @method('DELETE')<button class="text-gray-400 hover:text-red-600"><i data-lucide="trash-2" class="w-4 h-4"></i></button></form>@endcan</div>@endforeach
                @if ($canEdit)<form method="POST" action="{{ route('tasks.attachments.store', $task) }}" enctype="multipart/form-data" class="mt-2 flex gap-2 items-center">@csrf<input type="file" name="files[]" multiple class="text-xs w-full"><button class="btn-outline text-xs">{{ __('ui.tickets.upload') }}</button></form>@error('files.*')<p class="text-xs text-red-600">{{ $message }}</p>@enderror @endif
            </section>
        </div>

        <section class="card">
            <h2 class="card-title">{{ __('ui.tickets.comments') }} ({{ $task->comments->count() }})</h2>
            <ul class="space-y-3 mb-4">
                @foreach ($task->comments as $comment)
                    <li class="flex gap-3"><span class="w-9 h-9 rounded-full bg-lime-soft text-brand-900 grid place-items-center text-xs font-bold shrink-0">{{ $comment->author?->initials ?? '—' }}</span>
                        <div class="flex-1 text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <span><b>{{ $comment->author?->name ?? __('activity.system') }}</b> <span class="text-xs text-gray-500">{{ $comment->created_at->diffForHumans() }}</span>
                                    @if ($comment->edited_at)<span class="text-xs text-gray-400">· {{ __('ui.tickets.edited') }}</span>@endif</span>
                                @can('delete', $comment)
                                    <form method="POST" action="{{ route('comments.destroy', $comment) }}" onsubmit="return confirm(@js(__('ui.common.confirm_delete')))">@csrf @method('DELETE')<button class="text-xs text-gray-400 hover:text-red-600">{{ __('ui.common.delete') }}</button></form>
                                @endcan
                            </div>
                            @if ($comment->trashed())
                                <div class="mt-1 rounded-lg bg-gray-50 px-3 py-2 text-[13px] italic text-gray-500">{{ __('ui.tickets.comment_deleted') }}@if ($comment->deletedBy) · {{ $comment->deletedBy->name }}@endif</div>
                            @else
                                <div class="mt-1 rounded-lg bg-gray-50 px-3 py-2 text-[13px] whitespace-pre-line">{{ $comment->body }}</div>
                                @include('tickets._comment_files', ['comment' => $comment])
                            @endif
                        </div></li>
                @endforeach
            </ul>
            @can('comment', $task)
                <form method="POST" action="{{ route('tasks.comments.store', $task) }}" class="space-y-2" enctype="multipart/form-data" novalidate>@csrf
                    <div class="flex gap-2"><div class="flex-1"><input name="body" value="{{ old('body') }}" class="input py-2.5 @error('body') input-error @enderror" placeholder="{{ __('ui.tickets.add_comment') }} (@username)">@error('body')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div><button class="btn-primary">{{ __('ui.tickets.send') }}</button></div>
                    <input type="file" name="files[]" multiple class="text-xs">
                    @error('files.*')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                </form>
            @endcan
        </section>

        <section class="card"><h2 class="card-title">{{ __('ui.common.activity') }}</h2><x-activity-feed :activities="$task->timeline(15)" /></section>
    </div>

    <form method="POST" action="{{ route('tasks.update', $task) }}" class="card space-y-3 h-fit" novalidate x-data="{ status: @js(old('status', $task->status->value)) }">
        @csrf @method('PUT')
        <h2 class="card-title flex items-center gap-2"><i data-lucide="info" class="w-4 h-4"></i>{{ __('ui.tasks.details') }}</h2>
        <x-field name="status" :label="__('ui.common.status')" required>
            <select name="status" id="status" x-model="status" class="input" @disabled(! $canEdit)>@foreach ($statuses as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach</select>
        </x-field>
        <x-field name="blocked_reason" :label="__('ui.tasks.blocked_reason')" x-show="status === 'blocked'" x-cloak required><textarea name="blocked_reason" id="blocked_reason" rows="2" class="input @error('blocked_reason') input-error @enderror" @disabled(! $canEdit)>{{ old('blocked_reason', $task->blocked_reason) }}</textarea></x-field>
        <x-field name="assignee_ids" :label="__('ui.common.assignees')"><x-multi-select name="assignee_ids" :options="$users->pluck('name', 'id')" :selected="old('assignee_ids', $task->assignees->pluck('id')->all())" /></x-field>
        <x-field name="priority" :label="__('ui.common.priority')" required><select name="priority" id="priority" class="input" @disabled(! $canEdit)>@foreach ($priorities as $p)<option value="{{ $p->value }}" @selected(old('priority', $task->priority->value) === $p->value)>{{ $p->label() }}</option>@endforeach</select></x-field>
        <x-field name="due_date" :label="__('ui.common.due_date')"><input type="date" name="due_date" id="due_date" value="{{ old('due_date', $task->due_date?->toDateString()) }}" class="input" @disabled(! $canEdit)></x-field>
        <x-field name="team_id" :label="__('ui.common.team')"><select name="team_id" id="team_id" class="input" @disabled(! $canEdit || ! $canPlan)>@foreach ($teams as $t)<option value="{{ $t->id }}" @selected(old('team_id', $task->team_id) == $t->id)>{{ $t->name }}</option>@endforeach</select></x-field>
        <x-field name="sprint_id" :label="__('ui.nav.sprints')" :hint="__('ui.tasks.sprint_hint')"><select name="sprint_id" id="sprint_id" class="input" @disabled(! $canEdit || ! $canPlan)><option value="">{{ __('ui.nav.backlog') }}</option>@foreach ($sprints as $s)<option value="{{ $s->id }}" @selected(old('sprint_id', $task->sprint_id) == $s->id)>{{ $s->name }}</option>@endforeach</select></x-field>
        @if ($canEdit)<div class="flex gap-2 pt-3 border-t"><button class="btn-primary">{{ __('ui.common.save') }}</button><a href="{{ route('tasks.show', $task) }}" class="btn-outline">{{ __('ui.common.cancel') }}</a></div>@endif
    </form>
</div>

@can('remind', $task)
<x-modal name="remind" :title="__('ui.tickets.remind')" :open="$errors->has('user_ids') || $errors->has('remind_at')">
    <form method="POST" action="{{ route('tasks.reminders.store', $task) }}" class="space-y-3" novalidate>@csrf
        <x-field name="user_ids" :label="__('ui.tickets.remind_who')" required><x-multi-select name="user_ids" :options="$users->pluck('name', 'id')" :selected="old('user_ids', $task->assignees->pluck('id')->all())" /></x-field>
        <x-field name="remind_at" :label="__('ui.tickets.remind_when')" required><input type="datetime-local" name="remind_at" id="remind_at" value="{{ old('remind_at', now()->addDay()->format('Y-m-d\TH:i')) }}" class="input @error('remind_at') input-error @enderror"></x-field>
        <x-field name="message" :label="__('ui.tickets.remind_message')"><input name="message" id="message" class="input"></x-field>
        <div class="flex justify-end gap-2"><button type="button" class="btn-outline" @click="show = false">{{ __('ui.common.cancel') }}</button><button class="btn-primary">{{ __('ui.tickets.remind') }}</button></div>
    </form>
</x-modal>
@endcan
@endsection
