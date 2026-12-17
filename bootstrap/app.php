<?php

declare(strict_types=1);

use App\Exceptions\BusinessRuleException;
use App\Http\Middleware\EnsureNotGuest;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\LogRequestContext;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Support\TrustedProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // The one place that registers route files next to web.php; the order is the registration order.
        then: function (): void {
            Route::middleware('web')->group(function (): void {
                require base_path('routes/reports-export.php');
                require base_path('routes/tasks.php');
                require base_path('routes/tickets.php');
                require base_path('routes/components.php');
            });
        },
    )
    // Listeners are registered explicitly in App\Providers\NotificationEventServiceProvider; auto-discovery would register them twice.
    ->withEvents(discover: false)
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias(['role' => EnsureRole::class]);

        $middleware->web(append: [
            SetLocale::class,
            EnsureUserIsActive::class,
            EnsureNotGuest::class,
            LogRequestContext::class,
        ]);

        // global, so error pages and unmatched URLs carry the headers too
        $middleware->append(SecurityHeaders::class);

        // Behind a reverse proxy every visitor looks like the proxy, so the public page's 30-per-minute limit would
        // block everybody at once (6.2). TRUSTED_PROXIES names the proxy; with nothing set a forwarded address is
        // ignored rather than believed. The container does not exist yet, so the config file is read directly.
        $proxies = TrustedProxies::normalise((require __DIR__.'/../config/trustedproxy.php')['proxies'] ?? null);

        if ($proxies !== null) {
            $middleware->trustProxies(at: $proxies);
        }

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('overview'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Expected rule violations are logged as warnings on the "domain" channel, never as application errors.
        $exceptions->report(function (BusinessRuleException $e) {
            Log::channel('domain')->warning($e->getMessage(), ['exception' => class_basename($e)] + $e->context());
        })->stop();

        $exceptions->render(function (BusinessRuleException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        });
    })->create();
