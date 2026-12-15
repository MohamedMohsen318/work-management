<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Safe response headers for every web page. There is deliberately no script-src or style-src: the pages use
 * inline Alpine and Tailwind output, so a strict policy there would break them until it is tested in a browser.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! config('security.headers.enabled')) {
            return $response;
        }

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Content-Security-Policy' => "base-uri 'self'; object-src 'none'; frame-ancestors 'self'",
        ];

        // HSTS means "HTTPS only" to the browser, so it is sent over HTTPS alone (proxy headers count once trusted)
        if ($request->isSecure() && config('security.hsts.enabled')) {
            $headers['Strict-Transport-Security'] = 'max-age='.(int) config('security.hsts.max_age');
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
