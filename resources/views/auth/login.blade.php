@extends('layouts.app')

@section('title', __('auth.login'))

@section('content')
    <h1>{{ __('auth.login') }}</h1>

    @if ($errors->any())
        <ul class="errors">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('login.store') }}">
        @csrf

        <label for="email">{{ __('auth.fields.email') }}</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>

        <label for="password">{{ __('auth.fields.password') }}</label>
        <input id="password" type="password" name="password" autocomplete="current-password" required>

        <button type="submit">{{ __('auth.login') }}</button>
    </form>
@endsection
