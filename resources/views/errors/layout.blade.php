@php($locale = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') · {{ config('app.name') }}</title>
    @if (file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
    @endif
</head>
<body class="bg-gray-50 text-gray-800 antialiased">
<div class="min-h-screen grid place-items-center p-6 text-center">
    <div class="max-w-md">
        <div class="text-7xl font-bold text-brand-900">@yield('code')</div>
        <h1 class="mt-3 text-2xl font-bold text-brand-900">{{ __('errors.'.trim($__env->yieldContent('code')).'.title') }}</h1>
        <p class="mt-2 text-gray-600">{{ __('errors.'.trim($__env->yieldContent('code')).'.text') }}</p>
        @hasSection('detail')<p class="mt-2 text-sm text-gray-500">@yield('detail')</p>@endif
        <a href="{{ url('/') }}" class="mt-6 inline-flex items-center rounded-lg bg-brand-900 px-5 py-2.5 text-sm font-semibold text-white">{{ __('errors.back') }}</a>
    </div>
</div>
</body>
</html>
