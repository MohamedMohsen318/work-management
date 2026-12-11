@extends('layouts.guest')
@section('title', __('ui.auth.reset'))
@section('heading', __('ui.auth.reset'))
@section('content')
    <form method="POST" action="{{ route('password.update') }}" class="space-y-4" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field name="email" :label="__('ui.auth.email')" required><input id="email" type="email" name="email" value="{{ old('email', $email) }}" class="input @error('email') input-error @enderror"></x-field>
        <x-field name="password" :label="__('ui.auth.new_password')" required><input id="password" type="password" name="password" class="input @error('password') input-error @enderror" autocomplete="new-password"></x-field>
        <x-field name="password_confirmation" :label="__('ui.auth.password_confirm')" required><input id="password_confirmation" type="password" name="password_confirmation" class="input"></x-field>
        <button class="btn-primary w-full justify-center">{{ __('ui.auth.reset') }}</button>
    </form>
@endsection
