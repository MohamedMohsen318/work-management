@php($locale = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Tajawal:wght@400;500;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50 font-sans text-gray-800 antialiased">
<div class="min-h-screen grid place-items-center p-4">
    <div class="w-full max-w-md">
        <div class="flex items-center justify-between mb-6">
            <div class="flex items-center gap-2.5">
                <svg viewBox="0 0 32 32" class="w-10 h-10" aria-hidden="true"><path d="M5 20c0-9 6-15 17-15 0 10-6 17-14 17-1.5 0-3-.7-3-2Z" fill="#b6f03c"/><path d="M12 27c0-6 4-11 11-12 0 7-4 12-9 12-1 0-2-.3-2-.9Z" fill="#14783f"/></svg>
                <div class="leading-tight"><div class="text-2xl font-bold text-brand-900">M.M.G</div><div class="text-xs text-gray-600">{{ __('ui.app.tagline') }}</div></div>
            </div>
            <div class="flex rounded-lg border border-gray-200 overflow-hidden text-xs font-semibold">
                @foreach (config('app.available_locales') as $code => $name)
                    <form method="POST" action="{{ route('locale.update', $code) }}">@csrf
                        <button class="px-2.5 py-1.5 {{ $locale === $code ? 'bg-brand-900 text-white' : 'bg-white text-gray-600' }}" title="{{ $name }}">{{ strtoupper($code) }}</button>
                    </form>
                @endforeach
            </div>
        </div>
        <div class="card p-6 space-y-4">
            <h1 class="text-2xl font-bold text-brand-900">@yield('heading')</h1>
            <x-flash />
            @yield('content')
        </div>
    </div>
</div>
</body>
</html>
