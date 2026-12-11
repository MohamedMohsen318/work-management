@extends('layouts.app')
@section('title', __('ui.nav.profile'))
@section('crumb', __('ui.nav.profile'))
@section('content')
<x-page-header :title="__('ui.nav.profile')" :subtitle="$user->email" />
<form method="POST" action="{{ route('profile.update') }}" class="card max-w-2xl space-y-4" novalidate>
    @csrf @method('PATCH')
    <div class="flex items-center gap-3"><span class="w-14 h-14 rounded-full bg-brand-900 text-white grid place-items-center text-lg font-bold">{{ $user->initials }}</span>
        <div><div class="font-semibold">{{ $user->name }}</div><div class="text-sm text-gray-500 flex items-center gap-2"><x-badge :value="$user->role" /> {{ $user->team?->name }}</div></div></div>
    <x-field name="name" :label="__('ui.auth.name')" required><input id="name" name="name" value="{{ old('name', $user->name) }}" class="input @error('name') input-error @enderror"></x-field>
    <x-field name="locale" :label="__('ui.profile.language')" required><select id="locale" name="locale" class="input">@foreach (config('app.available_locales') as $code => $name)<option value="{{ $code }}" @selected(old('locale', $user->locale) === $code)>{{ $name }}</option>@endforeach</select></x-field>
    <input type="hidden" name="notify_by_email" value="0">
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify_by_email" value="1" class="accent-green-700" @checked(old('notify_by_email', $user->notify_by_email))>{{ __('ui.profile.email_notifications') }}</label>
    <div class="border-t pt-4 space-y-3"><h3 class="font-semibold text-brand-900">{{ __('ui.profile.change_password') }}</h3>
        <x-field name="current_password" :label="__('ui.profile.current_password')"><input id="current_password" type="password" name="current_password" class="input @error('current_password') input-error @enderror" autocomplete="current-password"></x-field>
        <x-field name="password" :label="__('ui.auth.new_password')"><input id="password" type="password" name="password" class="input @error('password') input-error @enderror" autocomplete="new-password"></x-field>
        <x-field name="password_confirmation" :label="__('ui.auth.password_confirm')"><input id="password_confirmation" type="password" name="password_confirmation" class="input" autocomplete="new-password"></x-field></div>
    <div class="flex justify-end"><button class="btn-primary">{{ __('ui.common.save') }}</button></div>
</form>
@can('viewReports', \App\Models\User::class)
<div class="card max-w-2xl">@include('reports._achievement-buttons', ['target' => $user])</div>
@include('employees._work', ['work' => $work])
@endcan
@endsection
