@extends('layouts.app')

@section('title', __('tickets.edit'))

@section('content')
    <h1>{{ __('tickets.edit') }} #{{ $ticket->number }}</h1>

    <form method="POST" action="{{ route('tickets.update', $ticket) }}">
        @csrf
        @method('PUT')
        @include('tickets._fields')
        <button type="submit">{{ __('app.save') }}</button>
    </form>
@endsection
