@extends('layouts.app')

@section('title', __('tickets.create'))

@section('content')
    <h1>{{ __('tickets.create') }}</h1>

    <form method="POST" action="{{ route('tickets.store') }}">
        @csrf
        @include('tickets._fields', ['ticket' => null])
        <button type="submit">{{ __('tickets.save') }}</button>
    </form>
@endsection
