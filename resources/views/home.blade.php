@extends('layouts.app')

@section('title', __('app.home'))

@section('content')
    <h1>{{ __('app.welcome', ['name' => auth()->user()->name]) }}</h1>
@endsection
