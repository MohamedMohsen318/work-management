<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('auth.login.title') }}</title>
</head>
<body>
    <main>
        <h1>{{ __('auth.login.title') }}</h1>

        <form method="POST" action="{{ route('login.store') }}">
            @csrf

            <p>
                <label for="email">{{ __('auth.fields.email') }}</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </p>

            @error('email')
                <p role="alert">{{ $message }}</p>
            @enderror

            <p>
                <label for="password">{{ __('auth.fields.password') }}</label>
                <input id="password" type="password" name="password" required autocomplete="current-password">
            </p>

            @error('password')
                <p role="alert">{{ $message }}</p>
            @enderror

            <p>
                <label for="remember">
                    <input id="remember" type="checkbox" name="remember" value="1" @checked(old('remember'))>
                    {{ __('auth.fields.remember') }}
                </label>
            </p>

            <button type="submit">{{ __('auth.login.submit') }}</button>
        </form>
    </main>
</body>
</html>
