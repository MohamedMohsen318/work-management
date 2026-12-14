@extends('layouts.app')
@section('title', __('ui.nav.notifications'))
@section('crumb', __('ui.nav.notifications'))
@section('content')
<x-page-header :title="__('ui.nav.notifications')" />
<div class="flex flex-wrap items-center justify-between gap-3">
    <div class="flex gap-2">
        <a href="{{ route('notifications.index', array_diff_key($filters, ['read' => 1])) }}" class="rounded-full px-5 py-2 text-sm {{ empty($filters['read']) ? 'bg-lime font-semibold' : 'bg-white border' }}">{{ __('ui.notifications.all') }} ({{ $counts['all'] }})</a>
        <a href="{{ route('notifications.index', array_merge($filters, ['read' => 'unread'])) }}" class="rounded-full px-5 py-2 text-sm {{ ($filters['read'] ?? null) === 'unread' ? 'bg-lime font-semibold' : 'bg-white border' }}">{{ __('ui.notifications.unread') }} ({{ $counts['unread'] }})</a>
    </div>
    <form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button class="btn-primary"><i data-lucide="check" class="w-4 h-4"></i>{{ __('ui.notifications.mark_all') }}</button></form>
</div>
<form method="GET" action="{{ route('notifications.index') }}" class="card flex flex-wrap gap-4 items-end">
    <div><label class="label text-xs" for="type">{{ __('ui.notifications.event_type') }}</label>
        <select id="type" name="type" onchange="this.form.submit()" class="input w-56"><option value="">{{ __('ui.notifications.all_types') }}</option>@foreach ($types as $type)<option value="{{ $type->value }}" @selected(($filters['type'] ?? null) === $type->value)>{{ $type->label() }}</option>@endforeach</select></div>
    <div><label class="label text-xs" for="read">{{ __('ui.notifications.read_status') }}</label>
        <select id="read" name="read" onchange="this.form.submit()" class="input w-56"><option value="">{{ __('ui.common.all') }}</option><option value="unread" @selected(($filters['read'] ?? null) === 'unread')>{{ __('ui.notifications.unread') }}</option><option value="read" @selected(($filters['read'] ?? null) === 'read')>{{ __('ui.notifications.read') }}</option></select></div>
</form>

<section class="card p-0 overflow-hidden"><div class="tbl-wrap"><table class="tbl w-full">
    <thead><tr><th class="w-full">{{ __('ui.notifications.event') }}</th><th>{{ __('ui.common.reference') }}</th><th>{{ __('ui.notifications.time') }}</th><th></th></tr></thead>
    @php($groups = $notifications->getCollection()->groupBy(fn ($n) => $n->created_at->isToday() ? __('ui.notifications.today') : __('ui.notifications.earlier')))
    @forelse ($groups as $group => $rows)
        <tbody>
        <tr><td colspan="4" class="bg-gray-100 font-bold text-brand-900">{{ $group }} ({{ $rows->count() }})</td></tr>
        @foreach ($rows as $n)
            {{-- QA-01: an item the recipient can no longer see shows no title, body or reference here either. --}}
            @php($mayShow = $visible[$n->getKey()] ?? true)
            <tr class="hover:bg-gray-50">
                <td><a href="{{ route('notifications.show', $n) }}" class="flex items-center gap-3">
                    <span class="w-2 h-2 rounded-full shrink-0 {{ $n->isUnread() ? 'bg-green-500' : 'bg-transparent' }}"></span>
                    <span class="w-9 h-9 rounded-lg border bg-white grid place-items-center shrink-0"><i data-lucide="{{ $n->type->icon() }}" class="w-4 h-4"></i></span>
                    <span class="min-w-0"><b class="block text-[13px]">{{ $mayShow ? $n->title : __('ui.notifications.item_gone') }}</b><span class="text-xs text-gray-600 whitespace-normal">{{ $mayShow ? $n->body : '' }}</span></span></a></td>
                <td>@if ($mayShow && $n->reference())<span class="inline-flex items-center gap-2"><span class="rounded bg-lime-soft px-1.5 py-0.5 text-xs font-semibold text-brand-900">{{ $n->reference() }}</span>{{ \Illuminate\Support\Str::limit($n->data['ref_title'] ?? '', 32) }}</span>@endif</td>
                <td class="text-xs text-gray-700">{{ $n->created_at->isToday() ? $n->created_at->format('H:i') : $n->created_at->translatedFormat('M j, H:i') }}</td>
                <td><i data-lucide="chevron-right" class="w-4 h-4 rtl:rotate-180"></i></td>
            </tr>
        @endforeach
        </tbody>
    @empty
        <tbody><x-empty-state :colspan="4" :text="__('ui.notifications.empty')" /></tbody>
    @endforelse
</table></div></section>
{{ $notifications->links() }}
@endsection