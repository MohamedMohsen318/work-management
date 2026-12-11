{{-- One tab of the "Needs attention" card. Needs $rows, $total and $showReason. --}}
<div class="tbl-wrap"><table class="tbl">
    <thead><tr>
        <th>{{ __('ui.common.reference') }}</th><th>{{ __('ui.common.title') }}</th><th>{{ __('ui.common.type') }}</th><th>{{ __('ui.common.assignees') }}</th><th>{{ __('ui.common.team') }}</th><th>{{ __('ui.common.status') }}</th><th>{{ __('ui.common.priority') }}</th><th>{{ __('ui.overview.pending') }}</th><th>{{ __('ui.common.due_date') }}</th>
        @if ($showReason)<th>{{ __('ui.tasks.blocked_reason') }}</th>@endif
    </tr></thead>
    <tbody>
    @forelse ($rows as $row)
        <tr data-row="{{ $row['type'] }}">
            <td><a class="link" href="{{ route($row['type'] === 'ticket' ? 'tickets.show' : 'tasks.show', $row['model']) }}">{{ $row['reference'] }}</a></td>
            <td class="wrap-cell">{{ $row['title'] }}</td>
            <td><span class="inline-flex items-center gap-1.5"><i data-lucide="{{ $row['type'] === 'ticket' ? 'ticket' : 'square-check' }}" class="w-4 h-4"></i>{{ __('ui.common.'.$row['type']) }}</span></td>
            <td><x-avatars :users="$row['assignees']" /></td>
            <td>{{ $row['team'] }}</td>
            <td><x-badge :value="$row['status']" /></td>
            <td><x-badge :value="$row['priority']" /></td>
            <td>{{ trans_choice('ui.common.days', $row['age_days'], ['count' => $row['age_days']]) }}</td>
            <td class="{{ $row['due'] && $row['due']->isPast() ? 'text-red-600' : '' }}">{{ $row['due']?->translatedFormat('M j, Y') ?? '—' }}</td>
            @if ($showReason)<td class="wrap-cell text-xs">{{ $row['blocked_reason'] }}</td>@endif
        </tr>
    @empty
        <x-empty-state :colspan="$showReason ? 10 : 9" :text="__('ui.overview.all_clear')" />
    @endforelse
    </tbody>
</table></div>
@if ($total > $rows->count())<p class="text-xs text-gray-500 mt-2">{{ __('overview.attention.showing', ['shown' => $rows->count(), 'total' => $total]) }}</p>@endif