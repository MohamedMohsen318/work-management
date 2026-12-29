@extends('layouts.app')

@section('title', __('app.profile'))

@section('content')
    <h1>{{ __('app.profile') }}</h1>

    <form method="POST" action="{{ route('profile.update') }}">
        @csrf
        @method('PUT')

        <label for="name">{{ __('app.name') }}</label>
        <input id="name" name="name" value="{{ old('name', $user->name) }}" required>

        <label for="email">{{ __('auth.fields.email') }}</label>
        <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required>

        <button type="submit">{{ __('app.save') }}</button>
    </form>

    <h2>{{ __('app.change_password') }}</h2>

    <form method="POST" action="{{ route('profile.password') }}">
        @csrf
        @method('PUT')

        <label for="current_password">{{ __('app.current_password') }}</label>
        <input id="current_password" type="password" name="current_password" autocomplete="current-password" required>

        <label for="password">{{ __('app.new_password') }}</label>
        <input id="password" type="password" name="password" autocomplete="new-password" required>

        <label for="password_confirmation">{{ __('app.confirm_password') }}</label>
        <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required>

        <button type="submit">{{ __('app.change_password') }}</button>
    </form>
@endsection
