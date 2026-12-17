@extends('layouts.app')

@section('title', $ticket->reference)
@section('crumb', $ticket->reference)

@php
    $crumbs = [
        __('ui.nav.tickets'),
        $ticket->reference,
    ];
@endphp

@section('content')

    {{-- ==================== Header ==================== --}}
    <div class="flex flex-wrap items-center justify-between gap-3">

        <h1 class="flex items-center gap-3 text-2xl md:text-3xl font-bold text-brand-900">
            <span class="rounded-xl bg-lime-soft px-3 py-1 text-sm font-semibold">
                {{ $ticket->reference }}
            </span>

            {{ $ticket->title }}
        </h1>

        <div class="flex flex-wrap gap-2" x-data>

            @if ($permissions->update)
                <button
                    type="button"
                    class="btn-outline"
                    @click="$dispatch('open-modal', 'edit')"
                >
                    <i data-lucide="pencil" class="w-4 h-4"></i>
                    {{ __('ui.common.edit') }}
                </button>
            @endif

            @if ($permissions->follow)
            @if ($isFollowing)
                <form method="POST" action="{{ route('tickets.unfollow', $ticket) }}">
                    @csrf
                    @method('DELETE')

                    <button class="btn-outline">
                        <i data-lucide="star" class="w-4 h-4"></i>
                        {{ __('ui.tickets.unfollow') }}
                    </button>
                </form>
            @else
                <form method="POST" action="{{ route('tickets.follow', $ticket) }}">
                    @csrf

                    <button class="btn-outline">
                        <i data-lucide="star" class="w-4 h-4"></i>
                        {{ __('ui.tickets.follow') }}
                    </button>
                </form>
            @endif
            @endif

            @if ($permissions->remind)
                <button
                    type="button"
                    class="btn-outline"
                    @click="$dispatch('open-modal', 'remind')"
                >
                    <i data-lucide="user-plus" class="w-4 h-4"></i>
                    {{ __('ui.tickets.remind') }}
                </button>
            @endif

            @if ($permissions->publish)
                <form method="POST" action="{{ route('tickets.status', $ticket) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="open"><button class="btn-primary" data-publish><i data-lucide="send" class="w-4 h-4"></i>{{ __('ticket_drafts.actions.publish') }}</button></form>
            @endif

            @if ($permissions->archive)
                @if ($openTasks !== [])
                    <button type="button" class="btn-outline" data-archive @click="$dispatch('open-modal', 'archive')"><i data-lucide="archive" class="w-4 h-4"></i>{{ __('ticket_drafts.actions.archive') }}</button>
                @else
                    <form method="POST" action="{{ route('tickets.status', $ticket) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="archived"><button class="btn-outline" data-archive><i data-lucide="archive" class="w-4 h-4"></i>{{ __('ticket_drafts.actions.archive') }}</button></form>
                @endif
            @endif

            @if ($permissions->unarchive)
                <form method="POST" action="{{ route('tickets.status', $ticket) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="open"><button class="btn-outline" data-unarchive><i data-lucide="archive-restore" class="w-4 h-4"></i>{{ __('ticket_drafts.actions.unarchive') }}</button></form>
            @endif

            @if ($permissions->resolve)
                @if ($ticket->status->isClosed())
                    <form method="POST" action="{{ route('tickets.status', $ticket) }}">
                        @csrf
                        @method('PATCH')

                        <input type="hidden" name="status" value="reopened">

                        <button class="btn-outline">
                            <i data-lucide="undo-2" class="w-4 h-4"></i>
                            {{ __('ui.tickets.reopen') }}
                        </button>
                    </form>
                @else
                    <button
                        type="button"
                        class="btn-primary"
                        @click="$dispatch('open-modal', 'resolve')"
                    >
                        <i data-lucide="circle-check" class="w-4 h-4"></i>
                        {{ __('ui.tickets.resolve') }}
                    </button>
                @endif
            @endif

        </div>
    </div>


    {{-- ==================== Main Layout ==================== --}}
    <div class="grid lg:grid-cols-[minmax(0,1fr)_32rem] gap-4">

        {{-- ==================== Main Content ==================== --}}
        <div class="space-y-4 min-w-0">

            @if ($internal)
            {{-- 1. Workflow Statistics --}}
            <div class="grid sm:grid-cols-3 gap-3">

                <x-stat-card
                    :label="__('enums.workflow_owner.tech')"
                    :value="$times['tech']"
                    icon="code-xml"
                    tone="good"
                    size="text-2xl"
                />

                <x-stat-card
                    :label="__('enums.workflow_owner.operations')"
                    :value="$times['operations']"
                    icon="settings"
                    tone="good"
                    size="text-2xl"
                />

                <x-stat-card
                    :label="__('enums.workflow_owner.customer')"
                    :value="$times['customer']"
                    icon="users"
                    tone="good"
                    size="text-2xl"
                />

            </div>
            @endif


            {{-- 2. Description --}}
            <section class="card">

                <h2 class="card-title">
                    {{ __('ui.common.description') }}
                </h2>

                <x-rich-text class="text-sm leading-relaxed" :value="$ticket->description" />

            </section>


            {{-- 3. Context --}}
            @if ($internal && $ticket->context)

                <section class="card">

                    <h2 class="card-title">
                        {{ __('ui.tickets.context') }}
                    </h2>

                    @php
                        $contextLabels = [
                            'source' => __('ui.tickets.context_source'),
                            'impact' => __('ui.tickets.context_impact'),
                            'affected_parties' => __('ui.tickets.context_affected'),
                        ];
                    @endphp

                    <ul class="list-disc ps-5 text-sm space-y-1">

                        @foreach ($ticket->context as $k => $v)
                            <li>
                                <b>{{ $contextLabels[$k] ?? $k }}:</b>
                                {{ is_array($v) ? implode(', ', $v) : $v }}
                            </li>
                        @endforeach

                    </ul>

                </section>

            @endif


            @if ($internal)
            {{-- 4. Internal notes: staff only, never on the client link --}}
            <section class="card">

                <h2 class="card-title">
                    {{ __('ui.tickets.comments_internal') }} ({{ $ticket->internalComments->count() }})
                </h2>

                <ul class="space-y-3 mb-4">

                    @foreach ($ticket->internalComments as $comment)
                        <li class="flex gap-3">

                            <span class="w-9 h-9 rounded-full bg-lime-soft text-brand-900 grid place-items-center text-xs font-bold shrink-0">
                                {{ $comment->author?->initials ?? '—' }}
                            </span>

                            <div class="flex-1 text-sm">

                                <div class="flex items-center justify-between gap-2">

                                    <span>
                                        <b>{{ $comment->author?->name ?? __('activity.system') }}</b>

                                        <span class="text-xs text-gray-500">
                                            {{ $comment->created_at->diffForHumans() }}
                                        </span>

                                        @if ($comment->edited_at)
                                            <span class="text-xs text-gray-400">· {{ __('ui.tickets.edited') }}</span>
                                        @endif
                                    </span>

                                    <div class="flex items-center gap-2">
                                        @unless ($comment->trashed())
                                            @can('changeVisibility', $comment)
                                                <form method="POST" action="{{ route('comments.visibility', $comment) }}">
                                                    @csrf
                                                    @method('PATCH')

                                                    <input type="hidden" name="visibility" value="customer">

                                                    <button class="text-xs text-gray-400 hover:text-brand-900">
                                                        {{ __('ui.tickets.send_to_customer') }}
                                                    </button>
                                                </form>
                                            @endcan
                                        @endunless

                                        @can('delete', $comment)
                                            <form
                                                method="POST"
                                                action="{{ route('comments.destroy', $comment) }}"
                                                onsubmit="return confirm(@js(__('ui.common.confirm_delete')))"
                                            >
                                                @csrf
                                                @method('DELETE')

                                                <button class="text-xs text-gray-400 hover:text-red-600">
                                                    {{ __('ui.common.delete') }}
                                                </button>
                                            </form>
                                        @endcan
                                    </div>

                                </div>

                                @if ($comment->trashed())
                                    <div class="mt-1 rounded-lg bg-gray-50 px-3 py-2 text-[13px] italic text-gray-500">
                                        {{ __('ui.tickets.comment_deleted') }}
                                        @if ($comment->deletedBy)
                                            · {{ $comment->deletedBy->name }}
                                        @endif
                                    </div>
                                @else
                                    <div class="mt-1 rounded-lg bg-gray-50 px-3 py-2 text-[13px] whitespace-pre-line">
                                        {{ $comment->body }}
                                    </div>

                                    @include('tickets._comment_files', ['comment' => $comment])
                                @endif

                            </div>

                        </li>
                    @endforeach

                </ul>

                @if ($permissions->comment)
                    <form
                        method="POST"
                        action="{{ route('tickets.comments.store', $ticket) }}"
                        class="space-y-2"
                        enctype="multipart/form-data"
                        novalidate
                    >
                        @csrf

                        <div>
                            <input
                                name="body"
                                value="{{ old('body') }}"
                                class="input py-2.5 @error('body') input-error @enderror"
                                placeholder="{{ __('ui.tickets.add_comment') }} (@username)"
                            >

                            @error('body')
                                <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <input type="file" name="files[]" multiple class="text-xs">

                            <select name="visibility" class="rounded-lg border px-2 py-1 text-xs bg-white">
                                <option value="internal" @selected(old('visibility') !== 'customer')>{{ __('enums.comment_visibility.internal') }}</option>
                                <option value="customer" @selected(old('visibility') === 'customer')>{{ __('enums.comment_visibility.customer') }}</option>
                            </select>

                            <button class="btn-primary ms-auto">{{ __('ui.tickets.send') }}</button>
                        </div>

                        @error('files.*')
                            <p class="text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </form>
                @endif

            </section>


            {{-- 5. Customer updates: stored for the client thread, never emailed --}}
            <section class="card">

                <h2 class="card-title">
                    {{ __('ui.tickets.comments_customer') }} ({{ $ticket->customerComments->count() }})
                </h2>

                <p class="text-xs text-gray-500 mb-3">{{ __('ui.tickets.customer_thread_hint') }}</p>

                <ul class="space-y-3 mb-4">

                    @foreach ($ticket->customerComments as $comment)
                        <li class="flex gap-3">

                            <span class="w-9 h-9 rounded-full bg-gray-100 text-brand-900 grid place-items-center text-xs font-bold shrink-0">
                                {{ $comment->author?->initials ?? '—' }}
                            </span>

                            <div class="flex-1 text-sm">

                                <div class="flex items-center justify-between gap-2">

                                    <span>
                                        <b>{{ $comment->author?->name ?? __('activity.system') }}</b>

                                        <span class="text-xs text-gray-500">
                                            {{ $comment->created_at->diffForHumans() }}
                                        </span>
                                    </span>

                                    <div class="flex items-center gap-2">
                                        @can('changeVisibility', $comment)
                                            <form method="POST" action="{{ route('comments.visibility', $comment) }}">
                                                @csrf
                                                @method('PATCH')

                                                <input type="hidden" name="visibility" value="internal">

                                                <button class="text-xs text-gray-400 hover:text-brand-900">
                                                    {{ __('ui.tickets.back_to_internal') }}
                                                </button>
                                            </form>
                                        @endcan

                                        @can('delete', $comment)
                                            <form
                                                method="POST"
                                                action="{{ route('comments.destroy', $comment) }}"
                                                onsubmit="return confirm(@js(__('ui.common.confirm_delete')))"
                                            >
                                                @csrf
                                                @method('DELETE')

                                                <button class="text-xs text-gray-400 hover:text-red-600">
                                                    {{ __('ui.common.delete') }}
                                                </button>
                                            </form>
                                        @endcan
                                    </div>

                                </div>

                                <div class="mt-1 rounded-lg bg-lime-soft/40 px-3 py-2 text-[13px] whitespace-pre-line">
                                    {{ $comment->body }}
                                </div>

                            </div>

                        </li>
                    @endforeach

                </ul>

                @if ($permissions->comment)
                    <form
                        method="POST"
                        action="{{ route('tickets.comments.store', $ticket) }}"
                        class="flex gap-2"
                        novalidate
                    >
                        @csrf

                        <input type="hidden" name="visibility" value="customer">

                        <div class="flex-1">
                            <input
                                name="body"
                                value="{{ old('visibility') === 'customer' ? old('body') : '' }}"
                                class="input py-2.5 @error('body') input-error @enderror"
                                placeholder="{{ __('ui.tickets.add_customer_update') }}"
                            >

                            @error('body')
                                <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <button class="btn-outline">{{ __('ui.tickets.send') }}</button>
                    </form>
                @endif

            </section>


            {{-- 5. Activity Feed --}}
            <section class="card">

                <h2 class="card-title">
                    {{ __('ui.common.activity') }}
                </h2>

                <x-activity-feed :activities="$ticket->timeline(15)" />

            </section>
            @endif

        </div>


        {{-- ==================== Sidebar ==================== --}}
        <div class="space-y-4 min-w-0">

            {{-- 6. Ticket Details --}}
            <section class="card text-sm">

                <h2 class="card-title">
                    {{ __('ui.common.details') }}
                </h2>

                <dl class="space-y-3">

                    {{-- Status --}}
                    <div class="flex items-center gap-3">

                        <dt class="flex items-center gap-2 w-28 font-semibold">
                            <i data-lucide="activity" class="w-4 h-4"></i>
                            {{ __('ui.common.status') }}
                        </dt>

                        <dd>

                            @if ($permissions->changeStatus && ! $ticket->status->isClosed())
                                {{-- A move may need the receiving team and a note (paper 4.3, 4.6), so the form submits
                                     on a button, not on change. The server re-validates the kind of the team. --}}
                                <form method="POST" action="{{ route('tickets.status', $ticket) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    @method('PATCH')

                                    <select
                                        name="status"
                                        class="rounded-lg border px-2 py-1 text-xs font-medium bg-white"
                                    >
                                        <option value="{{ $ticket->status->value }}" selected>
                                            {{ $ticket->status->label() }}
                                        </option>

                                        @foreach ($transitions as $next)
                                            <option value="{{ $next->value }}">
                                                {{ $next->label() }}
                                            </option>
                                        @endforeach

                                    </select>

                                    @if ($transitions->isNotEmpty())
                                        <select name="handoff_team_id" class="rounded-lg border px-2 py-1 text-xs bg-white">
                                            <option value="">{{ __('workflow.receiving_team') }}</option>
                                            @foreach ($handoffTeams->groupBy(fn ($team) => $team->kind->value) as $kind => $group)
                                                <optgroup label="{{ __('enums.team_kind.'.$kind) }}">
                                                    @foreach ($group as $team)
                                                        <option value="{{ $team->id }}" @selected((int) $ticket->team_id === (int) $team->id)>{{ $team->name }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>

                                        <input
                                            type="text"
                                            name="note"
                                            maxlength="2000"
                                            placeholder="{{ __('workflow.note') }}"
                                            class="rounded-lg border px-2 py-1 text-xs w-48"
                                        >

                                        <button type="submit" class="rounded-lg bg-brand-600 px-2 py-1 text-xs font-semibold text-white">
                                            {{ __('ui.common.move') }}
                                        </button>
                                    @endif
                                </form>
                            @else
                                <x-badge :value="$ticket->status" />
                            @endif

                        </dd>
                    </div>


                    {{-- Priority --}}
                    <div class="flex items-center gap-3">

                        <dt class="flex items-center gap-2 w-28 font-semibold">
                            <i data-lucide="flag" class="w-4 h-4"></i>
                            {{ __('ui.common.priority') }}
                        </dt>

                        <dd>
                            <x-badge :value="$ticket->priority" icon />
                        </dd>

                    </div>


                    {{-- Company, or the general ticket: a real case, never a blank --}}
                    @if ($internal)
                        <div class="flex items-center gap-3" data-company>
                            <dt class="flex items-center gap-2 w-28 font-semibold">
                                <i data-lucide="building-2" class="w-4 h-4"></i>
                                {{ __('company.field_label') }}
                            </dt>
                            <dd>
                                @if ($ticket->company)
                                    @if (! $ticket->company->trashed())
                                        <a class="link" href="{{ route('companies.edit', $ticket->company) }}">{{ $ticket->company->name }}</a>
                                    @else
                                        {{ $ticket->company->name }}
                                    @endif
                                @else
                                    <span class="text-gray-600">{{ __('company.general') }}</span>
                                @endif
                                @if ($ticket->reporter_name)
                                    <span class="text-xs text-gray-500">· {{ __('company.reporter') }}: {{ $ticket->reporter_name }}</span>
                                @endif
                            </dd>
                        </div>
                    @endif

                    {{-- Team and Category --}}
                    <div class="flex items-center gap-3">

                        <dt class="flex items-center gap-2 w-28 font-semibold">
                            <i data-lucide="layers" class="w-4 h-4"></i>
                            {{ $internal ? __('ui.common.team') : __('ui.common.category') }}
                        </dt>

                        <dd>
                            @if ($internal)
                                {{ $ticket->team->name }}
                                ·
                            @endif
                            {{ $ticket->category->label() }}
                        </dd>

                    </div>


                    @if ($internal)
                    {{-- Assignees --}}
                    <div class="flex gap-3">

                        <dt class="flex items-center gap-2 w-28 font-semibold self-start">
                            <i data-lucide="users" class="w-4 h-4"></i>
                            {{ __('ui.common.assignees') }}
                        </dt>

                        <dd class="flex flex-wrap gap-1.5">

                            @foreach ($ticket->assignees as $a)
                                <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs">
                                    {{ $a->name }}
                                </span>
                            @endforeach

                        </dd>

                    </div>


                    {{-- Followers --}}
                    <div class="flex gap-3">

                        <dt class="flex items-center gap-2 w-28 font-semibold self-start">
                            <i data-lucide="eye" class="w-4 h-4"></i>
                            {{ __('ui.tickets.followers') }}
                        </dt>

                        <dd class="flex flex-wrap gap-1.5">

                            @foreach ($ticket->followers as $a)
                                <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs">
                                    {{ $a->name }}
                                </span>
                            @endforeach

                        </dd>

                    </div>


                    @endif


                    {{-- Due Date --}}
                    <div class="flex items-center gap-3">

                        <dt class="flex items-center gap-2 w-28 font-semibold">
                            <i data-lucide="calendar" class="w-4 h-4"></i>
                            {{ __('ui.common.due_date') }}
                        </dt>

                        <dd class="{{ $ticket->isOverdue() ? 'text-red-600' : '' }}">
                            <x-tickets.countdown :ticket="$ticket" class="block text-xs font-medium" />
                            {{ $ticket->due_date?->translatedFormat('M j, Y · H:i') ?? '—' }}
                        </dd>

                    </div>


                    @if ($internal)
                    {{-- Creator --}}
                    <div class="flex items-center gap-3">

                        <dt class="flex items-center gap-2 w-28 font-semibold">
                            <i data-lucide="user" class="w-4 h-4"></i>
                            {{ __('ui.tickets.created_by') }}
                        </dt>

                        <dd>
                            <x-user-chip :user="$ticket->creator" />
                        </dd>

                    </div>
                    @endif

                </dl>

            </section>


            {{-- 6b. Client share link (admins and assignees) --}}
            @if ($permissions->share)
                @include('tickets._share')
            @endif


            {{-- 6c. Recurrence cluster (paper 4.8) --}}
            @if ($internal && $cluster !== null)
                <section class="card text-sm">

                    <h2 class="card-title">
                        {{ __('clusters.ticket_section') }}
                    </h2>

                    <div class="flex items-center gap-3">

                        <span class="flex items-center gap-2 w-28 font-semibold">
                            <i data-lucide="layers" class="w-4 h-4"></i>
                            {{ __('clusters.fields.title') }}
                        </span>

                        @can('viewAny', \App\Models\IssueCluster::class)
                            <a class="link" href="{{ route('clusters.show', $cluster) }}">{{ $cluster->title }}</a>
                        @else
                            <span>{{ $cluster->title }}</span>
                        @endcan

                        <x-badge :value="$cluster->status" />
                        <x-badge :value="$cluster->scope" />
                    </div>

                    <p class="text-xs text-gray-500 mt-2">
                        {{ __('clusters.ticket_section_hint', ['number' => $ticket->occurrence_number, 'count' => $cluster->occurrences_count]) }}
                    </p>

                </section>
            @endif

            {{-- 6d. Open tasks: what the closure guard looks at (paper 4.8.6) --}}
            @if ($internal && $openTasks !== [] && ! $ticket->status->isClosed())
                <section class="card text-sm" id="open-tasks">

                    <h2 class="card-title">
                        {{ __('workflow.open_tasks') }} ({{ count($openTasks) }})
                    </h2>

                    <ul class="space-y-1">
                        @foreach ($openTasks as $task)
                            <li>
                                <a class="link inline-flex items-center gap-1.5" href="{{ route('tasks.show', $task['id']) }}">
                                    <i data-lucide="square-check" class="w-4 h-4"></i>{{ $task['reference'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>

                    <p class="text-xs text-gray-500 mt-2">
                        {{ __('workflow.close_with_open_tasks', ['count' => count($openTasks), 'tasks' => collect($openTasks)->pluck('reference')->implode(', ')]) }}
                    </p>

                </section>
            @endif

            {{-- 7. Resolution --}}
            @if ($internal && $ticket->status->isClosed())
                <section class="card text-sm">

                    <h2 class="card-title">
                        {{ __('ui.tickets.resolution') }}
                    </h2>

                    <div class="flex items-center gap-3 mb-3">

                        <span class="flex items-center gap-2 w-28 font-semibold">
                            <i data-lucide="circle-check" class="w-4 h-4"></i>
                            {{ __('ui.tickets.result') }}
                        </span>

                        <x-badge :value="$ticket->resolution_result" />

                    </div>

                    <div class="flex gap-3">

                        <span class="flex items-start gap-2 w-28 font-semibold shrink-0">
                            <i data-lucide="file-text" class="w-4 h-4 mt-0.5"></i>
                            {{ __('ui.tickets.summary') }}
                        </span>

                        <p class="text-[13px] leading-relaxed">
                            {{ $ticket->resolution_summary }}
                        </p>

                    </div>

                    @if ($ticket->closure_reason !== null)
                        <div class="flex gap-3 mt-3">

                            <span class="flex items-start gap-2 w-28 font-semibold shrink-0">
                                <i data-lucide="alert-triangle" class="w-4 h-4 mt-0.5"></i>
                                {{ __('workflow.closure_reason') }}
                            </span>

                            <p class="text-[13px] leading-relaxed">
                                {{ $ticket->closure_reason }}
                            </p>

                        </div>
                    @endif

                </section>
            @endif


            @if ($internal)
            {{-- 8. Attachments --}}
            <section class="card text-sm">

                <h2 class="card-title">
                    {{ __('ui.tickets.attachments') }} ({{ $ticket->attachments->count() }})
                </h2>

                <div class="tbl-wrap">

                    <table class="tbl text-xs">
                        <tbody>

                            @forelse ($ticket->attachments as $file)
                                <tr>

                                    <td>

                                        <a
                                            class="link inline-flex items-center gap-1.5"
                                            href="{{ route('attachments.download', $file) }}"
                                        >
                                            <i data-lucide="file" class="w-4 h-4"></i>
                                            {{ $file->original_name }}
                                        </a>

                                        <div class="text-gray-500">
                                            {{ $file->extension() }}
                                            ·
                                            {{ $file->humanSize() }}
                                            ·
                                            {{ $file->uploader->name }}
                                            ·
                                            {{ $file->created_at->translatedFormat('M j, H:i') }}
                                        </div>

                                    </td>

                                    <td>

                                        @can('delete', $file)
                                            <form
                                                method="POST"
                                                action="{{ route('attachments.destroy', $file) }}"
                                                onsubmit="return confirm(@js(__('ui.common.confirm_delete')))"
                                            >
                                                @csrf
                                                @method('DELETE')

                                                <button
                                                    class="text-gray-400 hover:text-red-600"
                                                    aria-label="{{ __('ui.common.delete') }}"
                                                >
                                                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                                                </button>
                                            </form>
                                        @endcan

                                    </td>

                                </tr>
                            @empty
                                <x-empty-state :colspan="2" />
                            @endforelse

                        </tbody>
                    </table>

                </div>


                {{-- Upload Attachments --}}
                @if ($permissions->attach)
                    <form
                        method="POST"
                        action="{{ route('tickets.attachments.store', $ticket) }}"
                        enctype="multipart/form-data"
                        class="mt-3 flex flex-wrap gap-2 items-start"
                    >
                        @csrf

                        <div class="flex-1 min-w-[180px]">

                            <input
                                type="file"
                                name="files[]"
                                multiple
                                class="text-xs w-full"
                            >

                            @error('files')
                                <p class="text-xs text-red-600">
                                    {{ $message }}
                                </p>
                            @enderror

                            @error('files.*')
                                <p class="text-xs text-red-600">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>

                        <button class="btn-outline text-xs py-1 border-green-600">
                            <i data-lucide="upload" class="w-3.5 h-3.5"></i>
                            {{ __('ui.tickets.upload') }}
                        </button>

                    </form>
                @endif

            </section>


            {{-- 9. Links --}}
            <section class="card text-sm">

                <h2 class="card-title">
                    {{ __('ui.tickets.links') }} ({{ $ticket->links->count() }})
                </h2>

                <ul class="space-y-1.5">

                    @forelse ($ticket->links as $link)
                        <li class="flex items-center justify-between gap-2">

                            <a
                                class="text-blue-700 inline-flex items-center gap-1.5 truncate"
                                href="{{ $link->url }}"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                {{ $link->title }}
                                <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                            </a>

                            @if ($permissions->attach)
                                <form method="POST" action="{{ route('links.destroy', $link) }}">
                                    @csrf
                                    @method('DELETE')

                                    <button class="text-gray-400 hover:text-red-600">
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                </form>
                            @endif

                        </li>
                    @empty
                        <li>
                            <x-empty-state />
                        </li>
                    @endforelse

                </ul>


                {{-- Add Link --}}
                @if ($permissions->attach)
                    <form
                        method="POST"
                        action="{{ route('tickets.links.store', $ticket) }}"
                        class="mt-3 flex gap-2"
                        novalidate
                    >
                        @csrf

                        <div class="flex-1">

                            <input
                                name="url"
                                value="{{ old('url') }}"
                                placeholder="https://"
                                class="input text-xs @error('url') input-error @enderror"
                            >

                            @error('url')
                                <p class="text-xs text-red-600 mt-1">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>

                        <button class="btn-outline text-xs py-1 border-green-600">
                            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                            {{ __('ui.tickets.add_link') }}
                        </button>

                    </form>
                @endif

            </section>
            @endif

        </div>

    </div>


    {{-- ==================== Modals ==================== --}}


    {{-- 10. Resolve Modal --}}
    <x-modal
        name="resolve"
        :title="__('ui.tickets.resolve')"
        :open="$errors->has('result') || $errors->has('summary')"
    >
        <form
            method="POST"
            action="{{ route('tickets.resolve', $ticket) }}"
            class="space-y-3"
            novalidate
        >
            @csrf

            <x-field
                name="result"
                :label="__('ui.tickets.result')"
                required
            >
                <select name="result" id="result" class="input">

                    @foreach (\App\Enums\ResolutionResult::cases() as $r)
                        <option
                            value="{{ $r->value }}"
                            @selected(old('result') === $r->value)
                        >
                            {{ $r->label() }}
                        </option>
                    @endforeach

                </select>
            </x-field>


            <x-field
                name="summary"
                :label="__('ui.tickets.summary')"
                required
            >
                <textarea
                    name="summary"
                    id="summary"
                    rows="4"
                    class="input @error('summary') input-error @enderror"
                >{{ old('summary') }}</textarea>
            </x-field>

            <x-field
                name="closure_reason"
                :label="__('workflow.closure_reason')"
                :hint="__('workflow.close_with_open_tasks', ['count' => count($openTasks), 'tasks' => collect($openTasks)->pluck('reference')->implode(', ') ?: '—'])"
            >
                <textarea
                    name="closure_reason"
                    id="closure_reason"
                    rows="3"
                    class="input @error('closure_reason') input-error @enderror"
                >{{ old('closure_reason') }}</textarea>
            </x-field>


            <div class="flex justify-end gap-2">

                <button
                    type="button"
                    class="btn-outline"
                    @click="show = false"
                >
                    {{ __('ui.common.cancel') }}
                </button>

                <button class="btn-primary">
                    {{ __('ui.tickets.resolve') }}
                </button>

            </div>

        </form>
    </x-modal>


    {{-- 10b. Archive Modal: only shown when the ticket still has open tasks --}}
    @if ($permissions->archive && $openTasks !== [])
    <x-modal
        name="archive"
        :title="__('ticket_drafts.actions.archive')"
        :open="$errors->has('closure_reason')"
    >
        <form method="POST" action="{{ route('tickets.status', $ticket) }}" class="space-y-3" novalidate>
            @csrf
            @method('PATCH')
            <input type="hidden" name="status" value="archived">

            <p class="text-sm text-gray-600">
                {{ __('workflow.close_with_open_tasks', ['count' => count($openTasks), 'tasks' => collect($openTasks)->pluck('reference')->implode(', ')]) }}
            </p>

            <x-field name="closure_reason" :label="__('workflow.closure_reason')">
                <textarea name="closure_reason" id="archive_closure_reason" rows="3" class="input @error('closure_reason') input-error @enderror">{{ old('closure_reason') }}</textarea>
            </x-field>

            <div class="flex justify-end gap-2">
                <button type="button" class="btn-outline" @click="show = false">{{ __('ui.common.cancel') }}</button>
                <button class="btn-primary">{{ __('ticket_drafts.actions.archive') }}</button>
            </div>
        </form>
    </x-modal>
    @endif

    {{-- 11. Remind Modal --}}
    @if ($permissions->remind)
    <x-modal
        name="remind"
        :title="__('ui.tickets.remind')"
        :open="$errors->has('user_ids') || $errors->has('remind_at')"
    >
        <form
            method="POST"
            action="{{ route('tickets.reminders.store', $ticket) }}"
            class="space-y-3"
            novalidate
        >
            @csrf

            <x-field
                name="user_ids"
                :label="__('ui.tickets.remind_who')"
                required
            >
                <x-multi-select
                    name="user_ids"
                    :options="$users->pluck('name', 'id')"
                    :selected="old('user_ids', $ticket->assignees->pluck('id')->all())"
                />
            </x-field>


            <x-field
                name="remind_at"
                :label="__('ui.tickets.remind_when')"
                required
            >
                <input
                    type="datetime-local"
                    name="remind_at"
                    id="remind_at"
                    value="{{ old('remind_at', now()->addDay()->format('Y-m-d\TH:i')) }}"
                    class="input @error('remind_at') input-error @enderror"
                >
            </x-field>


            <x-field
                name="message"
                :label="__('ui.tickets.remind_message')"
            >
                <input
                    name="message"
                    id="message"
                    value="{{ old('message') }}"
                    class="input"
                >
            </x-field>


            <div class="flex justify-end gap-2">

                <button
                    type="button"
                    class="btn-outline"
                    @click="show = false"
                >
                    {{ __('ui.common.cancel') }}
                </button>

                <button class="btn-primary">
                    {{ __('ui.tickets.remind') }}
                </button>

            </div>

        </form>
    </x-modal>
    @endif


    {{-- 12. Edit Modal --}}
    @if ($permissions->update)
        <x-modal
            name="edit"
            :title="__('ui.tickets.edit')"
            max-width="max-w-2xl"
            :open="$errors->hasAny(['title', 'description', 'priority', 'due_date', 'assignee_ids'])"
        >
            <form
                method="POST"
                action="{{ route('tickets.update', $ticket) }}"
                class="space-y-3"
                novalidate
            >
                @csrf
                @method('PUT')


                {{-- Basic Information --}}
                <x-field
                    name="title"
                    :label="__('ui.common.title')"
                    required
                >
                    <input
                        name="title"
                        id="title"
                        value="{{ old('title', $ticket->title) }}"
                        class="input @error('title') input-error @enderror"
                    >
                </x-field>


                <x-field
                    name="description"
                    :label="__('ui.common.description')"
                    required
                >
                    <x-rich-editor name="description" :value="old('description', $ticket->description)" :invalid="$errors->has('description')" rows="5" />
                </x-field>


                @include('tickets._company-field', ['value' => old('company_id', $ticket->company_id), 'reporter' => old('reporter_name', $ticket->reporter_name), 'companies' => $companies])


                {{-- Team, Category, Priority and Due Date --}}
                <div class="grid sm:grid-cols-2 gap-3">

                    <x-field
                        name="team_id"
                        :label="__('ui.common.team')"
                    >
                        <select name="team_id" id="team_id" class="input">
                            @foreach ($teams as $t)
                                <option
                                    value="{{ $t->id }}"
                                    @selected(old('team_id', $ticket->team_id) == $t->id)
                                >
                                    {{ $t->name }}
                                </option>
                            @endforeach
                        </select>
                    </x-field>


                    <x-field
                        name="category"
                        :label="__('ui.common.category')"
                    >
                        <select name="category" id="category" class="input">
                            @foreach ($categories as $c)
                                <option
                                    value="{{ $c->value }}"
                                    @selected(old('category', $ticket->category->value) === $c->value)
                                >
                                    {{ $c->label() }}
                                </option>
                            @endforeach
                        </select>
                    </x-field>


                    <x-field
                        name="priority"
                        :label="__('ui.common.priority')"
                    >
                        <select name="priority" id="priority" class="input">
                            @foreach ($priorities as $p)
                                <option
                                    value="{{ $p->value }}"
                                    @selected(old('priority', $ticket->priority->value) === $p->value)
                                >
                                    {{ $p->label() }}
                                </option>
                            @endforeach
                        </select>
                    </x-field>


                    <x-field
                        name="due_date"
                        :label="__('ui.common.due_date')"
                    >
                        <input
                            type="date"
                            name="due_date"
                            id="due_date"
                            value="{{ old('due_date', $ticket->due_date?->toDateString()) }}"
                            class="input"
                        >
                    </x-field>

                </div>


                {{-- Context --}}
                <div class="grid sm:grid-cols-2 gap-3">

                    <x-field
                        name="context.source"
                        :label="__('ui.tickets.context_source')"
                    >
                        <input
                            name="context[source]"
                            value="{{ old('context.source', $ticket->context['source'] ?? '') }}"
                            class="input"
                        >
                    </x-field>


                    <x-field
                        name="context.affected_parties"
                        :label="__('ui.tickets.context_affected')"
                    >
                        <input
                            name="context[affected_parties]"
                            value="{{ old('context.affected_parties', $ticket->context['affected_parties'] ?? '') }}"
                            class="input"
                        >
                    </x-field>

                </div>


                <x-field
                    name="context.impact"
                    :label="__('ui.tickets.context_impact')"
                >
                    <textarea
                        name="context[impact]"
                        rows="3"
                        class="input"
                    >{{ old('context.impact', $ticket->context['impact'] ?? '') }}</textarea>
                </x-field>


                {{-- Assignees --}}
                <x-field
                    name="assignee_ids"
                    :label="__('ui.common.assignees')"
                    required
                >
                    <x-multi-select
                        name="assignee_ids"
                        :options="$assigneeUsers->pluck('name', 'id')"
                        :selected="old('assignee_ids', $ticket->assignees->pluck('id')->all())"
                        :invalid="$errors->has('assignee_ids')"
                    />
                </x-field>


                {{-- Technical Requirement --}}
                <input type="hidden" name="needs_tech" value="0">

                <label class="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        name="needs_tech"
                        value="1"
                        class="accent-green-700"
                        @checked(old('needs_tech', $ticket->needs_tech))
                    >

                    {{ __('ui.tickets.needs_tech') }}
                </label>


                {{-- Form Actions --}}
                <div class="flex justify-between gap-2">

                    @if ($permissions->delete)
                        <button
                            type="submit"
                            form="delete-ticket"
                            class="btn-danger"
                            onclick="return confirm(@js(__('ui.common.confirm_delete')))"
                        >
                            {{ __('ui.common.delete') }}
                        </button>
                    @else
                        <span></span>
                    @endif


                    <div class="flex gap-2">

                        <button
                            type="button"
                            class="btn-outline"
                            @click="show = false"
                        >
                            {{ __('ui.common.cancel') }}
                        </button>

                        <button class="btn-primary">
                            {{ __('ui.common.save') }}
                        </button>

                    </div>

                </div>

            </form>


            {{-- Delete Ticket --}}
            @if ($permissions->delete)
                <form
                    id="delete-ticket"
                    method="POST"
                    action="{{ route('tickets.destroy', $ticket) }}"
                >
                    @csrf
                    @method('DELETE')
                </form>
            @endif

        </x-modal>
    @endif

@endsection