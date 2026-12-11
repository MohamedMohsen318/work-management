@extends('layouts.app')
@section('title', __('ui.nav.users'))
@section('crumb', __('ui.nav.users'))
@section('content')
<x-page-header :title="__('ui.nav.users')" :subtitle="__('ui.users.subtitle')"><a class="btn-outline" href="{{ route('activity.index') }}">{{ __('activity_log.title') }}</a></x-page-header>
<form method="GET" action="{{ route('users.index') }}" class="flex gap-2"><div class="relative flex-1 max-w-md"><i data-lucide="search" class="w-4 h-4 absolute start-3 top-2.5 text-gray-400"></i><input name="q" value="{{ $q }}" class="input ps-9" placeholder="{{ __('ui.users.search') }}"></div><button class="btn-primary">{{ __('ui.common.search') }}</button></form>
<section class="card p-0"><div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>{{ __('ui.auth.name') }}</th><th>{{ __('ui.auth.email') }}</th><th>{{ __('ui.users.role') }}</th><th>{{ __('ui.common.team') }}</th><th>{{ __('ui.users.active') }}</th><th>{{ __('achievement.last_7') }}</th><th>{{ __('achievement.last_30') }}</th><th>{{ __('ui.users.last_login') }}</th><th></th></tr></thead>
    <tbody>
    @foreach ($users as $user)
        @php($self = $user->is(auth()->user()))
        <tr>
            <td><x-user-chip :user="$user" /><div class="text-xs text-gray-500">{{ '@'.$user->username }}</div>@include('reports._achievement-buttons', ['target' => $user])<a class="link text-xs" href="{{ route('employees.work', $user) }}">{{ __('employee_work.view') }}</a></td>
            <td>{{ $user->email }}</td>
            <td>@if ($self)<x-badge :value="$user->role" /><input type="hidden" name="role" value="{{ $user->role->value }}" form="user-{{ $user->id }}">
                @else<select name="role" form="user-{{ $user->id }}" class="input w-auto py-1 text-xs">@foreach ($roles as $role)<option value="{{ $role->value }}" @selected($user->role === $role)>{{ $role->label() }}</option>@endforeach</select>@endif</td>
            <td>@if ($self)—@else<select name="team_id" form="user-{{ $user->id }}" class="input w-auto py-1 text-xs"><option value="">—</option>@foreach ($teams as $team)<option value="{{ $team->id }}" @selected($user->team_id === $team->id)>{{ $team->name }}</option>@endforeach</select>@endif</td>
            <td>@unless ($self)<input type="hidden" name="is_active" value="0" form="user-{{ $user->id }}"><input type="checkbox" name="is_active" value="1" form="user-{{ $user->id }}" class="accent-green-700" @checked($user->is_active)>@else<span class="text-xs text-gray-400">—</span>@endunless</td>
            @foreach ($achievements[$user->id] as $done)<td><b>{{ $done['total'] }}</b><div class="text-xs text-gray-500">{{ __('achievement.breakdown', $done) }}</div></td>@endforeach
            <td class="text-xs">{{ $user->last_login_at?->diffForHumans() ?? '—' }}</td>
            <td>@unless ($self)<form id="user-{{ $user->id }}" method="POST" action="{{ route('users.update', $user) }}">@csrf @method('PATCH')<button class="btn-outline text-xs py-1">{{ __('ui.common.save') }}</button></form>@endunless</td>
        </tr>
    @endforeach
    </tbody>
</table></div></section>
{{ $users->links() }}
@endsection
