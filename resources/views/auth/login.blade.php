@extends('layouts.guest')
@section('title', __('ui.auth.login'))
@section('heading', __('ui.auth.login'))
@section('content')
    <form method="POST" action="{{ route('login.store') }}" class="space-y-4" novalidate>
        @csrf
        <x-field name="email" :label="__('ui.auth.email')" required><input id="email" type="email" name="email" value="{{ old('email') }}" class="input @error('email') input-error @enderror" autocomplete="username" autofocus></x-field>
        <x-field name="password" :label="__('ui.auth.password')" required><input id="password" type="password" name="password" class="input @error('password') input-error @enderror" autocomplete="current-password"></x-field>
        <div class="flex items-center justify-between text-sm">
            <label class="flex items-center gap-2"><input type="checkbox" name="remember" value="1" class="accent-green-700"> {{ __('ui.auth.remember') }}</label>
            <a class="link" href="{{ route('password.request') }}">{{ __('ui.auth.forgot') }}</a>
        </div>
        <button class="btn-primary w-full justify-center">{{ __('ui.auth.login') }}</button>
        <p class="text-sm text-center text-gray-600">{{ __('ui.auth.no_account') }} <a class="link" href="{{ route('register') }}">{{ __('ui.auth.register') }}</a></p>
    </form>
    @if (app()->environment('local'))
        <p class="text-xs text-gray-500 border-t pt-3">{{ __('ui.auth.demo_hint') }}: <code>admin@blend.test</code> / <code>password</code></p>
    @endif
@endsection
