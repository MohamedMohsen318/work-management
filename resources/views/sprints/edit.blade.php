@extends('layouts.app')
@section('title', __('ui.sprints.edit'))
@section('crumb', __('ui.sprints.edit'))
@php($crumbs = [__('ui.nav.sprints'), $sprint->name, __('ui.sprints.edit')])
@section('content')
<div class="card space-y-4 p-5">
    <h1 class="text-2xl md:text-3xl font-bold text-brand-900">{{ __('ui.sprints.edit') }}: {{ $sprint->name }}</h1>
    <form method="POST" action="{{ route('sprints.update', $sprint) }}" class="grid lg:grid-cols-5 gap-6" novalidate>
        @csrf @method('PUT')
        @include('sprints._form', ['sprint' => $sprint])
        <div class="lg:col-span-5 flex justify-end gap-2 border-t pt-4"><a href="{{ route('sprints.show', $sprint) }}" class="btn-outline">{{ __('ui.common.cancel') }}</a><button class="btn-primary">{{ __('ui.common.save') }}</button></div>
    </form>
</div>
@endsection
