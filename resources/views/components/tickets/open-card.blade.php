<x-stat-card :href="route('tickets.index')" :label="__('ticket_insights.open_card.title')" :value="$stats['total']" icon="ticket" tone="good" :hint="__('ticket_insights.open_card.hint', $stats)" />
