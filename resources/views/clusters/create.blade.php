@extends('layouts.app')
@section('title', __('clusters.create'))
@section('crumb', __('clusters.create'))
@php($crumbs = [__('clusters.title'), __('clusters.create')])
@section('content')
<x-page-header :title="__('clusters.create')" :subtitle="__('clusters.create_subtitle')" />
<div class="card p-5">
    <form method="POST" action="{{ route('clusters.store') }}" class="space-y-4" novalidate>
        @csrf
        @include('clusters._form', ['cluster' => $cluster])
        <div class="flex justify-end gap-2 border-t pt-4">
            <a href="{{ route('clusters.index') }}" class="btn-outline">{{ __('ui.common.cancel') }}</a>
            <button class="btn-primary">{{ __('clusters.create') }}</button>
        </div>
    </form>
</div>
@endsection
