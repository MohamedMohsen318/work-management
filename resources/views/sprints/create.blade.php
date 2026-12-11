@extends('layouts.app')
@section('title', __('ui.sprints.create'))
@section('crumb', __('ui.sprints.create'))
@php($crumbs = [__('ui.nav.sprints'), __('ui.sprints.create')])
@section('content')
<div class="card space-y-4 p-5">
    <div class="flex items-start gap-3"><i data-lucide="calendar" class="w-10 h-10 text-brand-900 shrink-0"></i><div><h1 class="text-2xl md:text-3xl font-bold text-brand-900">{{ __('ui.sprints.create') }}</h1><p class="text-sm text-gray-500">{{ __('ui.sprints.create_subtitle') }}</p></div></div>
    <div class="rounded-xl border border-lime bg-lime-soft px-4 py-3 text-sm font-semibold text-brand-900 flex items-center gap-2"><i data-lucide="info" class="w-4 h-4"></i>{{ __('ui.sprints.rule_one_active') }}</div>
    <form method="POST" action="{{ route('sprints.store') }}" class="grid lg:grid-cols-5 gap-6" novalidate>
        @csrf
        @include('sprints._form', ['sprint' => null])
        <div class="lg:col-span-5 flex justify-end gap-2 border-t pt-4"><a href="{{ route('sprints.index') }}" class="btn-outline">{{ __('ui.common.cancel') }}</a><button class="btn-primary">{{ __('ui.sprints.create') }}</button></div>
    </form>
</div>
@endsection
