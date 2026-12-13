<div class="grid grid-cols-1 sm:grid-cols-2 gap-4" data-dash="status-cards">
    <a href="{{ route('tickets.index', ['status' => 'draft']) }}" class="card p-4 flex items-center justify-between" data-dash-card="draft"><span><span class="block text-sm font-medium">{{ __('ticket_drafts.cards.draft') }}</span><span class="block text-xs text-gray-500">{{ __('ticket_drafts.cards.draft_hint') }}</span></span><span class="text-2xl font-bold text-brand-900" data-dash-count="draft">{{ $statusCards['draft'] }}</span></a>
    <a href="{{ route('tickets.index', ['status' => 'archived']) }}" class="card p-4 flex items-center justify-between" data-dash-card="archived"><span><span class="block text-sm font-medium">{{ __('ticket_drafts.cards.archived') }}</span><span class="block text-xs text-gray-500">{{ __('ticket_drafts.cards.archived_hint') }}</span></span><span class="text-2xl font-bold text-brand-900" data-dash-count="archived">{{ $statusCards['archived'] }}</span></a>
</div>

@if ($mine['internal'])
<div class="space-y-5" data-dash="mine">
    <div>
        <h2 class="text-lg font-bold text-brand-900 flex items-center gap-2"><i data-lucide="user-check" class="w-5 h-5"></i>{{ __('dashboard.mine.title') }}</h2>
        <p class="text-xs text-gray-500">{{ __('dashboard.mine.hint') }}</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <x-stat-card :label="__('dashboard.mine.open_tickets')" :value="$mine['counters']['open_tickets']" icon="ticket" />
        <x-stat-card :label="__('dashboard.mine.open_tasks')" :value="$mine['counters']['open_tasks']" icon="square-check" />
        <x-stat-card :label="__('dashboard.mine.overdue')" :value="$mine['counters']['overdue']" icon="alert-triangle" :tone="$mine['counters']['overdue'] !== 0 ? 'danger' : 'default'" :hint="__('dashboard.mine.overdue_hint')" />
        <x-stat-card :label="__('dashboard.mine.due_soon', ['days' => $mine['window_days']])" :value="$mine['counters']['due_soon']" icon="calendar" :hint="__('dashboard.mine.due_soon_hint')" />
    </div>

    <div class="grid lg:grid-cols-2 gap-4">
        <section class="card" data-dash-list="tickets">
            <div class="flex items-center justify-between gap-2 mb-3">
                <h3 class="text-lg font-bold text-brand-900 flex items-center gap-2"><i data-lucide="ticket" class="w-5 h-5"></i>{{ __('dashboard.mine.tickets') }}</h3>
                <a class="link text-sm" href="{{ route('tickets.index', ['assignee_id' => auth()->id()]) }}">{{ __('dashboard.mine.view_all') }}</a>
            </div>
            <div class="tbl-wrap"><table class="tbl">
                <thead><tr><th>{{ __('ui.common.reference') }}</th><th>{{ __('ui.common.title') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.common.due_date') }}</th></tr></thead>
                <tbody>
                @forelse ($mine['tickets'] as $ticket)
                    <tr data-dash-row="ticket">
                        <td><a class="link" href="{{ route('tickets.show', $ticket) }}">{{ $ticket->reference }}</a></td>
                        <td class="wrap-cell">{{ $ticket->title }}</td>
                        <td><x-badge :value="$ticket->status" /></td>
                        <td class="{{ $ticket->isOverdue() ? 'text-red-600' : '' }}">{{ $ticket->due_date?->translatedFormat('M j, Y') ?? '—' }}</td>
                    </tr>
                @empty
                    <x-empty-state :colspan="4" :text="__('dashboard.mine.no_tickets')" />
                @endforelse
                </tbody>
            </table></div>
        </section>

        <section class="card" data-dash-list="tasks">
            <div class="flex items-center justify-between gap-2 mb-3">
                <h3 class="text-lg font-bold text-brand-900 flex items-center gap-2"><i data-lucide="square-check" class="w-5 h-5"></i>{{ __('dashboard.mine.tasks') }}</h3>
                <a class="link text-sm" href="{{ route('tasks.index', ['assignee_ids' => [auth()->id()]]) }}">{{ __('dashboard.mine.view_all') }}</a>
            </div>
            <div class="tbl-wrap"><table class="tbl">
                <thead><tr><th>{{ __('ui.common.reference') }}</th><th>{{ __('ui.common.title') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.common.due_date') }}</th></tr></thead>
                <tbody>
                @forelse ($mine['tasks'] as $task)
                    <tr data-dash-row="task">
                        <td><a class="link" href="{{ route('tasks.show', $task) }}">{{ $task->reference }}</a></td>
                        <td class="wrap-cell">{{ $task->title }}</td>
                        <td><x-badge :value="$task->status" /></td>
                        <td class="{{ $task->isOverdue() ? 'text-red-600' : '' }}">{{ $task->due_date?->translatedFormat('M j, Y') ?? '—' }}</td>
                    </tr>
                @empty
                    <x-empty-state :colspan="4" :text="__('dashboard.mine.no_tasks')" />
                @endforelse
                </tbody>
            </table></div>
        </section>
    </div>

    <div class="grid lg:grid-cols-2 gap-4">
        <section class="card" data-dash-list="deadlines">
            <h3 class="text-lg font-bold text-brand-900 flex items-center gap-2 mb-3"><i data-lucide="calendar" class="w-5 h-5"></i>{{ __('dashboard.deadlines.title', ['days' => $mine['window_days']]) }}</h3>
            <div class="tbl-wrap"><table class="tbl">
                <thead><tr><th>{{ __('ui.common.type') }}</th><th>{{ __('ui.common.reference') }}</th><th>{{ __('ui.common.title') }}</th><th>{{ __('ui.common.due_date') }}</th></tr></thead>
                <tbody>
                @forelse ($mine['deadlines'] as $row)
                    <tr data-dash-row="{{ $row['type'] }}">
                        <td><span class="inline-flex items-center gap-1.5"><i data-lucide="{{ $row['type'] === 'ticket' ? 'ticket' : 'square-check' }}" class="w-4 h-4"></i>{{ __('ui.common.'.$row['type']) }}</span></td>
                        <td><a class="link" href="{{ route($row['type'] === 'ticket' ? 'tickets.show' : 'tasks.show', $row['model']) }}">{{ $row['reference'] }}</a></td>
                        <td class="wrap-cell">{{ $row['title'] }}</td>
                        <td>{{ $row['due']->translatedFormat('M j, Y') }}</td>
                    </tr>
                @empty
                    <x-empty-state :colspan="4" :text="__('dashboard.deadlines.none', ['days' => $mine['window_days']])" />
                @endforelse
                </tbody>
            </table></div>
        </section>

        <section class="card" data-dash-list="activity">
            <h3 class="text-lg font-bold text-brand-900 flex items-center gap-2 mb-3"><i data-lucide="activity" class="w-5 h-5"></i>{{ __('dashboard.activity.title') }}</h3>
            @if ($mine['activity']->isEmpty())
                <x-empty-state :text="__('dashboard.activity.none')" />
            @else
                <x-activity-feed :activities="$mine['activity']" />
            @endif
        </section>
    </div>
</div>
@endif
