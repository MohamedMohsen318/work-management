<a href="{{ route('tickets.index') }}" class="block hover:opacity-90" aria-label="{{ __('ticket_insights.open_card.title') }}">
    <x-stat-card
        :label="__('ticket_insights.open_card.title')"
        :value="$stats['total']"
        icon="ticket"
        tone="good"
        :hint="__('ticket_insights.open_card.hint', ['drafts' => $stats['drafts'], 'critical' => $stats['critical'], 'unassigned' => $stats['unassigned'], 'overdue' => $stats['overdue']])" />
</a>
