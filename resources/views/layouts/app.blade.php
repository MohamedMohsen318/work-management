<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    @auth
        <nav>
            <a href="{{ route('home') }}">{{ __('app.home') }}</a>
            <a href="{{ route('tickets.index') }}">{{ __('tickets.list') }}</a>
            <a href="{{ route('tickets.create') }}">{{ __('tickets.create') }}</a>
            <a href="{{ route('profile.edit') }}">{{ __('app.profile') }}</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit">{{ __('auth.logout') }}</button>
            </form>
        </nav>
    @endauth

    <main>
        @if (session('status'))
            <p class="status">{{ session('status') }}</p>
        @endif

        @if ($errors->any() && ! request()->routeIs('tickets.create'))
            <ul class="errors">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        @yield('content')
    </main>
</body>
</html>
