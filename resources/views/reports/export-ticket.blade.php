<h3>{{ $values['number'] }} — {{ $values['title'] }}</h3>
<div class="meta">
    @foreach (['team', 'company', 'category', 'priority', 'status', 'assignees', 'created', 'resolved'] as $key)
        <b>{{ $labels[$key] }}:</b> {{ $values[$key] !== '' ? $values[$key] : '—' }}@if (! $loop->last) | @endif
    @endforeach
</div>
@if ($values['description'] !== '')
    <p style="white-space: pre-line">{{ $values['description'] }}</p>
@endif
<hr>
