<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\DemoGuest;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the public demo visitor read-only. Only that one account is affected; everyone else passes untouched.
 * The rule is the kind of request, not "block every POST": signing out and picking a language are allowed,
 * and a few GET routes that write something (read marks, export log) are refused.
 */
class EnsureNotGuest
{
    private const SIGN_OUT = 'logout';

    private const LANGUAGE = 'locale.update';

    /** reads that still write a row */
    private const READS_THAT_WRITE = [
        'notifications.show',
        'reports.tickets.export.file',
        'reports.achievement.export',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! DemoGuest::is($request->user())) {
            return $next($request);
        }

        $route = $request->route()?->getName();

        if ($route === self::SIGN_OUT) {
            return $next($request);
        }

        if ($route === self::LANGUAGE) {
            return $this->switchLanguage($request);
        }

        if ($request->isMethodSafe() && ! in_array($route, self::READS_THAT_WRITE, true)) {
            return $next($request);
        }

        abort(403, __('demo_guest.read_only'));
    }

    // the language lives in the session only: the shared account itself is never written
    private function switchLanguage(Request $request): Response
    {
        $locale = (string) $request->route('locale');

        abort_unless(array_key_exists($locale, (array) config('app.available_locales')), 404);

        $request->session()->put('locale', $locale);

        return back();
    }
}
