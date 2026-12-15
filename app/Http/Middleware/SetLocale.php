<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\DemoGuest;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/** Picks the UI language: signed-in user's preference > session (language switcher) > application default. */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $available = array_keys((array) config('app.available_locales'));
        // the shared demo visitor is never written to, so its language comes from the session
        $locale = DemoGuest::is($request->user())
            ? $request->session()->get('locale') ?? $request->user()->locale ?? config('app.locale')
            : $request->user()?->locale ?? $request->session()->get('locale') ?? config('app.locale');

        if (! in_array($locale, $available, true)) {
            $locale = config('app.fallback_locale');
        }

        App::setLocale($locale);
        Carbon::setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', App::getLocale());

        return $response;
    }
}
