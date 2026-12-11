<a href="{{ route('backlog.index') }}" class="block hover:opacity-90" aria-label="{{ __('task_planning.backlog_card.title') }}">
    <x-stat-card
        :label="__('task_planning.backlog_card.title')"
        :value="$stats['total']"
        icon="clipboard-check"
        tone="good"
        :hint="__('task_planning.backlog_card.hint', ['drafts' => $stats['drafts'], 'critical' => $stats['critical'], 'unassigned' => $stats['unassigned'], 'overdue' => $stats['overdue']])" />
</a>
