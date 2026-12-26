<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <main>
        @yield('content')

        @auth
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit">{{ __('auth.logout') }}</button>
            </form>
        @endauth
    </main>
</body>
</html>
