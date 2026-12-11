@extends('layouts.guest')
@section('title', __('ui.auth.register'))
@section('heading', __('ui.auth.register'))
@section('content')
    <form method="POST" action="{{ route('register.store') }}" class="space-y-3" novalidate>
        @csrf
        <x-field name="name" :label="__('ui.auth.name')" required><input id="name" name="name" value="{{ old('name') }}" class="input @error('name') input-error @enderror"></x-field>
        <x-field name="username" :label="__('ui.auth.username')" required :hint="__('ui.auth.username_hint')"><input id="username" name="username" value="{{ old('username') }}" class="input @error('username') input-error @enderror"></x-field>
        <x-field name="email" :label="__('ui.auth.email')" required><input id="email" type="email" name="email" value="{{ old('email') }}" class="input @error('email') input-error @enderror"></x-field>
        <x-field name="team_id" :label="__('ui.common.team')"><select id="team_id" name="team_id" class="input"><option value="">—</option>@foreach ($teams as $team)<option value="{{ $team->id }}" @selected(old('team_id') == $team->id)>{{ $team->name }}</option>@endforeach</select></x-field>
        <x-field name="password" :label="__('ui.auth.password')" required><input id="password" type="password" name="password" class="input @error('password') input-error @enderror" autocomplete="new-password"></x-field>
        <x-field name="password_confirmation" :label="__('ui.auth.password_confirm')" required><input id="password_confirmation" type="password" name="password_confirmation" class="input" autocomplete="new-password"></x-field>
        <button class="btn-primary w-full justify-center">{{ __('ui.auth.register') }}</button>
        <p class="text-sm text-center text-gray-600">{{ __('ui.auth.have_account') }} <a class="link" href="{{ route('login') }}">{{ __('ui.auth.login') }}</a></p>
    </form>
@endsection
