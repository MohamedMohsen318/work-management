@extends('layouts.guest')
@section('title', __('ui.auth.login'))
@section('heading', __('ui.auth.login'))
@section('content')
    <form method="POST" action="{{ route('login.store') }}" class="space-y-4" novalidate
          x-data="{ loading: false, reveal: false }" @submit="loading = true" @pageshow.window="loading = false" :aria-busy="loading ? 'true' : 'false'">
        @csrf
        @if ($errors->any())
            <div id="login-errors" role="alert" class="sr-only">
                <p>{{ __('login_ui.errors_title') }}</p>
                <ul>@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
            </div>
        @endif
        <x-field name="email" :label="__('ui.auth.email')" required>
            <input id="email" type="email" name="email" value="{{ old('email') }}" dir="ltr" inputmode="email" autocapitalize="none" spellcheck="false"
                   class="input @error('email') input-error @enderror" autocomplete="username" autofocus required aria-required="true"
                   @error('email') aria-invalid="true" aria-describedby="login-errors" @enderror>
        </x-field>
        <x-field name="password" :label="__('ui.auth.password')" required>
            <div class="relative">
                <input id="password" type="password" :type="reveal ? 'text' : 'password'" name="password" dir="ltr"
                       class="input pe-20 @error('password') input-error @enderror" autocomplete="current-password" required aria-required="true"
                       @error('password') aria-invalid="true" aria-describedby="login-errors" @enderror>
                <button type="button" x-cloak @click="reveal = !reveal" :aria-pressed="reveal ? 'true' : 'false'" aria-controls="password"
                        class="absolute inset-y-0 end-0 px-3 text-xs font-semibold text-brand-900 rounded-e-lg focus:outline-none focus:ring-2 focus:ring-lime">
                    <span x-show="!reveal">{{ __('login_ui.show_password') }}</span>
                    <span x-show="reveal" x-cloak>{{ __('login_ui.hide_password') }}</span>
                </button>
            </div>
        </x-field>
        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
            <label class="flex items-center gap-2"><input type="checkbox" name="remember" value="1" class="accent-green-700"> {{ __('ui.auth.remember') }}</label>
            <a class="link" href="{{ route('password.request') }}">{{ __('ui.auth.forgot') }}</a>
        </div>
        <button class="btn-primary w-full justify-center disabled:opacity-60 disabled:cursor-not-allowed" :disabled="loading">
            <span x-show="!loading">{{ __('ui.auth.login') }}</span>
            <span x-show="loading" x-cloak>{{ __('login_ui.signing_in') }}</span>
        </button>
    </form>
    @include('partials.demo-accounts')
    @include('partials.demo-guest')
@endsection
