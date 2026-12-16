<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tasks area routes (loader)
|--------------------------------------------------------------------------
| Registered in bootstrap/app.php inside the "web" group. Every partial in routes/tasks/ is loaded behind "auth",
| so a partial declares only its own routes.
| Paths avoid the "/tasks/{task}" shape on purpose: web.php registers it first and would swallow them.
*/

Route::middleware('auth')->group(function (): void {
    foreach (glob(__DIR__.'/tasks/*.php') ?: [] as $partial) {
        require $partial;
    }
});
