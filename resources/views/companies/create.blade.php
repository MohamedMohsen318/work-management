@extends('layouts.app')
@section('title', __('company.create'))
@section('crumb', __('company.create'))
@php($crumbs = [__('company.title'), __('company.create')])
@section('content')
<x-page-header :title="__('company.create')" :subtitle="__('company.create_subtitle')" />
<div class="card p-5">
    <form method="POST" action="{{ route('companies.store') }}" class="space-y-4" novalidate>
        @csrf
        @include('companies._form', ['company' => null])
        <div class="flex justify-end gap-2 border-t pt-4">
            <a href="{{ route('companies.index') }}" class="btn-outline">{{ __('ui.common.cancel') }}</a>
            <button class="btn-primary">{{ __('company.create') }}</button>
        </div>
    </form>
</div>
@endsection
