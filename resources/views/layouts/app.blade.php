@php $locale = app()->getLocale(); @endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', __('ui.nav.overview')) · {{ config('app.name') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Tajawal:wght@400;500;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50 font-sans text-gray-800 antialiased">
@php
    $nav = [
        ['overview', 'ui.nav.overview', 'home', 'overview'],
        ['tickets.index', 'ui.nav.tickets', 'ticket', 'tickets.*'],
        ['tasks.index', 'ui.nav.tasks', 'square-check', 'tasks.*'],
        ['backlog.index', 'ui.nav.backlog', 'layers', 'backlog.*'],
        ['sprints.index', 'ui.nav.sprints', 'zap', 'sprints.*'],
        ['reports.tickets', 'ui.nav.ticket_performance', 'bar-chart-3', 'reports.tickets*'],
        ['reports.tasks', 'ui.nav.task_performance', 'bar-chart-2', 'reports.tasks'],
        ['reports.sprints', 'ui.nav.sprint_performance', 'trending-up', 'reports.sprints'],
        ['reports.companies', 'ui.nav.company_report', 'building-2', 'reports.companies'],
        ['reports.recurrences', 'ui.nav.recurrence_report', 'repeat', 'reports.recurrences'],
        ['reports.systems', 'ui.nav.system_report', 'server', 'reports.systems'],
        ['reports.handoffs', 'ui.nav.handoff_report', 'move-horizontal', 'reports.handoffs'],
        ['notifications.index', 'ui.nav.notifications', 'bell', 'notifications.*'],
    ];
    if (auth()->user()->can('viewAny', \App\Models\IssueCluster::class)) {
        $nav[] = ['clusters.index', 'ui.nav.clusters', 'layers', 'clusters.*'];
    }
    if (auth()->user()->can('viewAny', \App\Models\Company::class)) {
        $nav[] = ['companies.index', 'company.nav', 'building-2', 'companies.*'];
    }
    if (auth()->user()->isAdmin()) {
        $nav[] = ['users.index', 'ui.nav.users', 'shield', 'users.*'];
    }
@endphp
<div class="flex min-h-screen" x-data="{ sidebar: false }">
    <div x-show="sidebar" x-cloak @click="sidebar = false" class="fixed inset-0 z-30 bg-black/40 md:hidden"></div>

    <aside :class="sidebar ? 'translate-x-0' : 'max-md:ltr:-translate-x-full max-md:rtl:translate-x-full'"
           class="fixed md:sticky top-0 z-40 h-screen w-64 md:w-60 shrink-0 bg-white border-e border-gray-200 p-3 transition-transform overflow-y-auto">
        <div class="px-2 py-4 flex items-center gap-2.5">
            <svg viewBox="0 0 32 32" class="w-9 h-9" aria-hidden="true"><path d="M5 20c0-9 6-15 17-15 0 10-6 17-14 17-1.5 0-3-.7-3-2Z" fill="#b6f03c"/><path d="M12 27c0-6 4-11 11-12 0 7-4 12-9 12-1 0-2-.3-2-.9Z" fill="#14783f"/></svg>
            <div class="leading-tight"><div class="text-2xl font-bold text-brand-900 tracking-tight">M.M.G</div><div class="text-xs font-medium text-gray-700">{{ __('ui.app.tagline') }}</div></div>
        </div>
        <nav class="space-y-1 mt-3">
            @foreach ($nav as [$route, $label, $icon, $match])
                <a href="{{ route($route) }}"
                   class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium {{ request()->routeIs($match) ? 'bg-lime text-brand-900 font-semibold' : 'text-gray-700 hover:bg-gray-100' }}">
                    <i data-lucide="{{ $icon }}" class="w-[18px] h-[18px]"></i>{{ __($label) }}
                </a>
            @endforeach
        </nav>
    </aside>

    <div class="flex-1 min-w-0 overflow-x-clip">
        <header class="sticky top-0 z-20 h-14 bg-white/95 backdrop-blur border-b border-gray-200 flex items-center gap-3 px-4 md:px-6">
            <button class="md:hidden p-2 -ms-2 rounded-lg hover:bg-gray-100" @click="sidebar = true" aria-label="{{ __('ui.nav.menu') }}"><i data-lucide="menu" class="w-5 h-5"></i></button>

            <nav class="text-sm text-gray-600 flex items-center gap-1.5 min-w-0 truncate" aria-label="Breadcrumb">
                <a href="{{ route('overview') }}"><i data-lucide="home" class="w-4 h-4"></i></a>
                @isset($crumbs)
                    @foreach ($crumbs as $crumb)
                        <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-gray-400 rtl:rotate-180"></i>
                        <span class="{{ $loop->last ? 'font-semibold text-brand-900' : '' }}">{{ $crumb }}</span>
                    @endforeach
                @else
                    <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-gray-400 rtl:rotate-180"></i>
                    <span class="font-semibold text-brand-900">@yield('crumb', __('ui.nav.overview'))</span>
                @endisset
            </nav>

            <form method="GET" action="{{ route('search') }}" class="hidden sm:block flex-1 max-w-xl ms-auto relative">
                <i data-lucide="search" class="w-4 h-4 absolute start-3 top-2.5 text-gray-400"></i>
                <input name="q" class="input ps-9" placeholder="{{ __('ui.app.search') }}" value="{{ request('q') }}">
            </form>

            <div class="ms-auto sm:ms-0 flex items-center gap-2">
                {{-- language switcher --}}
                <div class="flex rounded-lg border border-gray-200 overflow-hidden text-xs font-semibold">
                    @foreach (config('app.available_locales') as $code => $name)
                        <form method="POST" action="{{ route('locale.update', $code) }}">@csrf
                            <button class="px-2.5 py-1.5 {{ $locale === $code ? 'bg-brand-900 text-white' : 'bg-white text-gray-600 hover:bg-gray-50' }}" title="{{ $name }}">{{ strtoupper($code) }}</button>
                        </form>
                    @endforeach
                </div>

                {{-- notifications bell --}}
                <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false">
                    <button @click="open = !open" :class="open && 'bg-lime'" class="relative p-2 rounded-lg hover:bg-gray-100" aria-label="{{ __('ui.nav.notifications') }}">
                        <i data-lucide="bell" class="w-5 h-5"></i>
                        @if ($unreadCount > 0)<span class="absolute top-1 end-1 min-w-[16px] h-4 px-1 rounded-full bg-red-500 text-white text-[10px] leading-4 text-center font-bold">{{ $unreadCount }}</span>@endif
                    </button>
                    <div x-show="open" x-cloak @click.outside="open = false" class="absolute end-0 mt-2 w-[min(24rem,92vw)] bg-white border border-gray-200 rounded-2xl shadow-xl p-4 z-50">
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="text-lg font-bold text-brand-900">{{ __('ui.nav.notifications') }}</h3>
                            <form method="POST" action="{{ route('notifications.read-all') }}">@csrf
                                <button class="text-sm font-semibold text-brand-800 inline-flex items-center gap-1"><i data-lucide="check" class="w-4 h-4"></i>{{ __('ui.notifications.mark_all') }}</button>
                            </form>
                        </div>
                        <div class="flex gap-2 mb-2 text-sm"><span class="rounded-full bg-lime px-3 py-1 font-semibold">{{ __('ui.notifications.all') }} ({{ $totalNotifications }})</span><span class="rounded-full border px-3 py-1">{{ __('ui.notifications.unread') }} ({{ $unreadCount }})</span></div>
                        <ul class="divide-y max-h-[60vh] overflow-y-auto">
                            @forelse ($latestNotifications as $n)
                                <li><a href="{{ route('notifications.show', $n) }}" class="flex gap-3 py-3 hover:bg-gray-50">
                                    <span class="relative w-9 h-9 shrink-0 rounded-lg border grid place-items-center">
                                        @if ($n->isUnread())<span class="absolute -start-2 top-3 w-1.5 h-1.5 rounded-full bg-green-500"></span>@endif
                                        <i data-lucide="{{ $n->type->icon() }}" class="w-4 h-4"></i>
                                    </span>
                                    <div class="min-w-0 flex-1 text-sm">
                                        <div class="flex justify-between gap-2"><b>{{ $n->title }}</b><span class="text-xs text-gray-500 shrink-0">{{ $n->created_at->diffForHumans(short: true) }}</span></div>
                                        <div class="text-gray-600 text-xs">{{ $n->body }}</div>
                                        @if ($n->reference())<div class="mt-1 flex items-center gap-2 text-xs"><span class="rounded bg-lime-soft px-1.5 py-0.5 font-semibold text-brand-900">{{ $n->reference() }}</span><span class="truncate">{{ $n->data['ref_title'] ?? '' }}</span></div>@endif
                                    </div></a></li>
                            @empty
                                <li class="py-6 text-center text-sm text-gray-500">{{ __('ui.notifications.empty') }}</li>
                            @endforelse
                        </ul>
                        <a href="{{ route('notifications.index') }}" class="block text-center font-semibold text-brand-800 pt-3 border-t text-sm">{{ __('ui.notifications.view_all') }} ›</a>
                    </div>
                </div>

                {{-- user menu --}}
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open" class="flex items-center gap-2 text-sm font-medium rounded-lg hover:bg-gray-100 p-1">
                        <span class="w-8 h-8 rounded-full bg-brand-900 text-white grid place-items-center text-xs">{{ auth()->user()->initials }}</span>
                        <span class="hidden sm:inline">{{ auth()->user()->name }}</span><i data-lucide="chevron-down" class="w-4 h-4 hidden sm:block"></i>
                    </button>
                    <div x-show="open" x-cloak @click.outside="open = false" class="absolute end-0 mt-2 w-56 bg-white border rounded-xl shadow-lg p-2 z-50 text-sm">
                        <div class="px-3 py-2 border-b mb-1"><div class="font-semibold">{{ auth()->user()->name }}</div><div class="text-xs text-gray-500">{{ auth()->user()->role->label() }}</div></div>
                        <a href="{{ route('profile.edit') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-gray-100"><i data-lucide="user" class="w-4 h-4"></i>{{ __('ui.nav.profile') }}</a>
                        <form method="POST" action="{{ route('logout') }}">@csrf<button class="w-full flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-gray-100 text-start"><i data-lucide="log-out" class="w-4 h-4"></i>{{ __('ui.nav.logout') }}</button></form>
                    </div>
                </div>
            </div>
        </header>

        <main class="p-4 md:p-6 space-y-5 min-w-0">
            <x-flash />
            @yield('content')
        </main>
    </div>
</div>
@stack('scripts')
</body>
</html>
