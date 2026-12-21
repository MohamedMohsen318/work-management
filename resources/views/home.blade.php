<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('home.title') }}</title>
</head>
<body>
    <main>
        <h1>{{ __('home.title') }}</h1>

        <p>{{ __('home.greeting', ['name' => auth()->user()->name]) }}</p>
        <p>{{ __('home.role', ['role' => auth()->user()->role->label()]) }}</p>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">{{ __('auth.logout') }}</button>
        </form>
    </main>
</body>
</html>
