@extends('layouts.guest')
@section('title', __('ui.auth.forgot'))
@section('heading', __('ui.auth.forgot'))
@section('content')
    <p class="text-sm text-gray-600">{{ __('ui.auth.forgot_text') }}</p>
    <form method="POST" action="{{ route('password.email') }}" class="space-y-4" novalidate>
        @csrf
        <x-field name="email" :label="__('ui.auth.email')" required><input id="email" type="email" name="email" value="{{ old('email') }}" class="input @error('email') input-error @enderror" autofocus></x-field>
        <button class="btn-primary w-full justify-center">{{ __('ui.auth.send_link') }}</button>
        <p class="text-sm text-center"><a class="link" href="{{ route('login') }}">{{ __('ui.auth.back_to_login') }}</a></p>
    </form>
@endsection
