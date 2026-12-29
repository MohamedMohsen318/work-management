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

    <a href="{{ route('tickets.create') }}">{{ __('tickets.create') }}</a>
@endsection
