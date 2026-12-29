@extends('layouts.app')

@section('title', __('app.home'))

@section('content')
    <h1>{{ __('app.welcome', ['name' => auth()->user()->name]) }}</h1>

    <p>
        <a class="button" href="{{ route('tickets.create') }}">{{ __('tickets.create') }}</a>
        <a class="button" href="{{ route('tickets.index') }}">{{ __('tickets.list') }}</a>
    </p>

    <dl class="counts">
        <div><dt>{{ __('app.open') }}</dt><dd>{{ $openCount }}</dd></div>
        <div><dt>{{ __('app.assigned') }}</dt><dd>{{ $assignedCount }}</dd></div>
        <div><dt>{{ __('app.created') }}</dt><dd>{{ $createdCount }}</dd></div>
    </dl>

    <h2>{{ __('app.latest') }}</h2>

    <ul>
        @forelse ($latest as $ticket)
            <li><a href="{{ route('tickets.show', $ticket) }}">#{{ $ticket->number }} {{ $ticket->title }}</a></li>
        @empty
            <li>{{ __('tickets.empty') }}</li>
        @endforelse
    </ul>
@endsection
