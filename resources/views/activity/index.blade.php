@extends('layouts.app')
@section('title', __('activity_log.title'))
@section('crumb', __('activity_log.title'))
@section('content')
<x-page-header :title="__('activity_log.title')" :subtitle="__('activity_log.subtitle')" />

<form method="GET" action="{{ route('activity.index') }}" class="flex flex-wrap items-end gap-2" novalidate>
    <x-filter-select name="event" :label="__('activity_log.event')" :options="$events" :value="$filters['event'] ?? null" />
    <x-filter-select name="causer_id" :label="__('activity_log.causer')" :options="$causers" :value="$filters['causer_id'] ?? null" />
    <x-filter-select name="subject_type" :label="__('activity_log.subject')" :options="collect($types)->mapWithKeys(fn ($t) => [$t => __('activity_log.types.'.$t)])" :value="$filters['subject_type'] ?? null" />
    <label class="text-xs text-gray-600">{{ __('activity_log.date_from') }}<input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="input w-auto block"></label>
    <label class="text-xs text-gray-600">{{ __('activity_log.date_to') }}<input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="input w-auto block"></label>
    <button class="btn-primary">{{ __('activity_log.apply') }}</button>
    <a class="link text-sm" href="{{ route('activity.index') }}">{{ __('activity_log.reset') }}</a>
</form>
@if ($errors->any())<p class="text-xs text-red-600">{{ $errors->first() }}</p>@endif

<section class="card p-0"><div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>{{ __('activity_log.when') }}</th><th>{{ __('activity_log.event') }}</th><th>{{ __('activity_log.details') }}</th><th>{{ __('activity_log.subject') }}</th></tr></thead>
    <tbody>
    @forelse ($logs as $log)
        @php($subject = $subjects[$log->subject_type][$log->subject_id] ?? null)
        <tr data-log="{{ $log->id }}">
            <td class="text-xs whitespace-nowrap">{{ $log->created_at->setTimezone(\App\Services\Reports\AchievementReport::TIMEZONE)->format('Y-m-d H:i') }}</td>
            <td class="whitespace-nowrap">{{ $log->event->label() }}</td>
            <td>{{ \App\Support\ActivityPresenter::describe($log) }}</td>
            <td>
                @if ($log->subject_type)
                    <span class="text-xs text-gray-500">{{ in_array($log->subject_type, $types, true) ? __('activity_log.types.'.$log->subject_type) : $log->subject_type }}</span>
                    @if (! $subject)
                        #{{ $log->subject_id }}
                    @elseif (in_array($log->subject_type, ['ticket', 'task'], true))
                        @if ($subject->trashed()){{ $subject->reference }}@else<a class="link" href="{{ route($log->subject_type.'s.show', $subject) }}">{{ $subject->reference }}</a>@endif
                    @else
                        {{ $subject->name ?? '#'.$log->subject_id }}
                    @endif
                @endif
            </td>
        </tr>
    @empty
        <x-empty-state :colspan="4" />
    @endforelse
    </tbody>
</table></div></section>
{{ $logs->links() }}
@endsection
