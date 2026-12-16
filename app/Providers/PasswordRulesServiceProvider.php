<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

/** The default password rule. */
class PasswordRulesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Password::defaults(fn (): Password => $this->app->isProduction()
            ? Password::min(10)->mixedCase()->numbers()->uncompromised()
            : Password::min(8));
    }
}
