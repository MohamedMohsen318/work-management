@extends('layouts.app')
@section('title', __('client_accounts.title'))
@section('crumb', __('client_accounts.title'))
@section('content')
<x-page-header :title="__('client_accounts.title')" :subtitle="__('client_accounts.subtitle')" />
<form method="POST" action="{{ route('admin.clients.store') }}" class="card space-y-4 max-w-xl" novalidate>
    @csrf
    <x-field name="name" :label="__('client_accounts.name')" required><input id="name" type="text" name="name" value="{{ old('name') }}" class="input @error('name') input-error @enderror" autofocus></x-field>
    <x-field name="username" :label="__('client_accounts.username')" required><input id="username" type="text" name="username" value="{{ old('username') }}" class="input @error('username') input-error @enderror" autocomplete="off"></x-field>
    <x-field name="email" :label="__('client_accounts.email')" required><input id="email" type="email" name="email" value="{{ old('email') }}" class="input @error('email') input-error @enderror" autocomplete="off"></x-field>
    <x-field name="team_id" :label="__('client_accounts.team')">
        <select id="team_id" name="team_id" class="input @error('team_id') input-error @enderror">
            <option value="">{{ __('client_accounts.no_team') }}</option>
            @foreach ($teams as $team)
                <option value="{{ $team->id }}" @selected(old('team_id') == $team->id)>{{ $team->name }}</option>
            @endforeach
        </select>
    </x-field>
    <x-field name="password" :label="__('client_accounts.password')" required><input id="password" type="password" name="password" class="input @error('password') input-error @enderror" autocomplete="new-password"></x-field>
    <x-field name="password_confirmation" :label="__('client_accounts.password_confirmation')" required><input id="password_confirmation" type="password" name="password_confirmation" class="input" autocomplete="new-password"></x-field>
    <p class="text-xs text-gray-500">{{ __('client_accounts.hint') }}</p>
    <div class="flex gap-2">
        <button class="btn-primary">{{ __('client_accounts.submit') }}</button>
        <a class="btn-outline" href="{{ route('users.index') }}">{{ __('client_accounts.cancel') }}</a>
    </div>
</form>
@endsection
