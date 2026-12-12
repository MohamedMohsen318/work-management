<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\Route;

/**
 * routes/client-accounts.php is registered in bootstrap/app.php by the project owner. Until that is done the tests of
 * the client account screen load the file themselves; once it is registered this trait does nothing and can be deleted.
 */
trait LoadsClientAccountRoutes
{
    protected function loadClientAccountRoutes(): void
    {
        if (Route::has('admin.clients.create')) {
            return;
        }

        Route::middleware('web')->group(base_path('routes/client-accounts.php'));
        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();
    }
}
