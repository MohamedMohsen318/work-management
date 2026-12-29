@extends('layouts.app')

@section('title', '#'.$ticket->number.' '.$ticket->title)

@section('content')
    <header class="stub">
        <span class="number" dir="ltr">#{{ $ticket->number }}</span>
        <h1>{{ $ticket->title }}</h1>
    </header>

    <p class="description">{{ $ticket->description }}</p>

    <dl>
        <dt>{{ __('tickets.fields.status') }}</dt>
        <dd>{{ $ticket->status->label() }}</dd>
        <dt>{{ __('tickets.fields.priority') }}</dt>
        <dd>{{ $ticket->priority->label() }}</dd>
        <dt>{{ __('tickets.fields.category') }}</dt>
        <dd>{{ $ticket->category?->name ?? __('tickets.none') }}</dd>
        <dt>{{ __('tickets.fields.assignee') }}</dt>
        <dd>{{ $ticket->assignee?->name ?? __('tickets.none') }}</dd>
        <dt>{{ __('tickets.fields.due_date') }}</dt>
        <dd>{{ $ticket->due_date?->format('Y-m-d') ?? __('tickets.none') }}</dd>
        <dt>{{ __('tickets.fields.creator') }}</dt>
        <dd>{{ $ticket->creator?->name ?? __('tickets.none') }}</dd>
    </dl>

    <p><a class="button" href="{{ route('tickets.edit', $ticket) }}">{{ __('tickets.edit') }}</a></p>

    @foreach (\App\Support\TicketTransitions::from($ticket->status) as $status => $move)
        <form method="POST" action="{{ route('tickets.status', $ticket) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="hidden" name="expected_status" value="{{ $ticket->status->value }}">

            @if (\App\Support\TicketTransitions::requiresReason($move))
                <label for="reason_{{ $move }}">{{ __('tickets.reason') }}</label>
                <textarea id="reason_{{ $move }}" name="reason" rows="2" minlength="10" maxlength="500" required></textarea>
            @endif

            <button type="submit">{{ __('tickets.moves.'.$move) }}</button>
        </form>
    @endforeach
@endsection
