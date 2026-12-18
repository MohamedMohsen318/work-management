<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\LogRequestContext;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Providers\TrustedProxies;
use App\Services\Rules\BusinessRuleException;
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

        then: function (): void {
            Route::middleware('web')->group(function (): void {
                require base_path('routes/reports-export.php');
                require base_path('routes/tasks.php');
                require base_path('routes/tickets.php');
                require base_path('routes/components.php');
            });
        },
    )
    ->withCommands([__DIR__.'/../app/Commands'])

    ->withEvents(discover: false)
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias(['role' => EnsureRole::class]);

        $middleware->web(append: [
            SetLocale::class,
            EnsureUserIsActive::class,
            LogRequestContext::class,
        ]);

        $middleware->append(SecurityHeaders::class);

        $proxies = TrustedProxies::normalise((require __DIR__.'/../config/trustedproxy.php')['proxies'] ?? null);

        if ($proxies !== null) {
            $middleware->trustProxies(at: $proxies);
        }

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('overview'));
    })
    ->withExceptions(function (Exceptions $exceptions) {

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
