@extends('layouts.app')
@section('title', __('employee_work.title'))
@section('crumb', __('employee_work.title'))
@section('content')
<x-page-header :title="$user->name" :subtitle="__('employee_work.title')" />
<div class="card flex flex-wrap items-center gap-2 text-sm"><x-user-chip :user="$user" /><x-badge :value="$user->role" /><span class="text-gray-500">{{ $user->team?->name }}</span></div>
@include('employees._work', ['work' => $work])
@endsection
