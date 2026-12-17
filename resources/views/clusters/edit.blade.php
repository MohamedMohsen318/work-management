@extends('layouts.app')
@section('title', __('clusters.edit'))
@section('crumb', __('clusters.edit'))
@php($crumbs = [__('clusters.title'), $cluster->title, __('clusters.edit')])
@section('content')
<x-page-header :title="__('clusters.edit')" :subtitle="__('clusters.edit_subtitle')" />
<div class="card p-5">
    <form method="POST" action="{{ route('clusters.update', $cluster) }}" class="space-y-4" novalidate>
        @csrf
        @method('PATCH')
        @include('clusters._form', ['cluster' => $cluster, 'scopes' => [], 'companies' => collect()])
        <div class="flex justify-end gap-2 border-t pt-4">
            <a href="{{ route('clusters.show', $cluster) }}" class="btn-outline">{{ __('ui.common.cancel') }}</a>
            <button class="btn-primary">{{ __('ui.common.save') }}</button>
        </div>
    </form>
</div>
@endsection
