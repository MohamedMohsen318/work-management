@php($locale = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title') · {{ config('app.name') }}</title>
    {{-- Self-hosted (6.2, G-6): a customer visit must not call a third party, so both families ship with the app. --}}
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('fonts/inter-latin-400.woff2') }}" crossorigin>
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('fonts/tajawal-arabic-400.woff2') }}" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/public-fonts.css') }}">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-gray-50 font-sans text-gray-800 antialiased">
<div class="min-h-screen p-4 md:p-8">
    <div class="mx-auto w-full max-w-3xl space-y-4">
        <div class="flex items-center gap-2.5">
            <svg viewBox="0 0 32 32" class="w-10 h-10" aria-hidden="true"><path d="M5 20c0-9 6-15 17-15 0 10-6 17-14 17-1.5 0-3-.7-3-2Z" fill="#b6f03c"/><path d="M12 27c0-6 4-11 11-12 0 7-4 12-9 12-1 0-2-.3-2-.9Z" fill="#14783f"/></svg>
            <div class="text-2xl font-bold text-brand-900 tracking-tight">M.M.G</div>
        </div>

        @yield('content')

        <p class="text-center text-xs text-gray-500">{{ __('share.public.footer', ['app' => config('app.name')]) }}</p>
    </div>
</div>
</body>
</html>
