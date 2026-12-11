<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\Route;

/**
 * routes/tasks.php is registered in bootstrap/app.php by the project owner. Until that is done the tests of the tasks
 * area load the file themselves; once it is registered this trait does nothing and can be deleted.
 */
trait LoadsTaskAreaRoutes
{
    protected function loadTaskAreaRoutes(): void
    {
        if (Route::has('tasks.stalled.index') || Route::has('tasks.workload')) {
            return;
        }

        Route::middleware('web')->group(base_path('routes/tasks.php'));
        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();
    }
}
