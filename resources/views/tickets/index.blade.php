@extends('layouts.app')

@section('title', __('tickets.list'))

@section('content')
    <h1>{{ __('tickets.list') }}</h1>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>{{ __('tickets.fields.title') }}</th>
                <th>{{ __('tickets.fields.status') }}</th>
                <th>{{ __('tickets.fields.priority') }}</th>
                <th>{{ __('tickets.fields.assignee') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tickets as $ticket)
                <tr>
                    <td>{{ $ticket->number }}</td>
                    <td><a href="{{ route('tickets.show', $ticket) }}">{{ $ticket->title }}</a></td>
                    <td>{{ $ticket->status->label() }}</td>
                    <td>{{ $ticket->priority->label() }}</td>
                    <td>{{ $ticket->assignee?->name ?? __('tickets.none') }}</td>
                </tr>
            @empty
                <tr><td colspan="5">{{ __('tickets.empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($tickets->previousPageUrl())
        <a href="{{ $tickets->previousPageUrl() }}">{{ __('tickets.previous') }}</a>
    @endif
    @if ($tickets->nextPageUrl())
        <a href="{{ $tickets->nextPageUrl() }}">{{ __('tickets.next') }}</a>
    @endif
@endsection
