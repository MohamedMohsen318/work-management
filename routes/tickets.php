<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Tickets area routes (loader)
|--------------------------------------------------------------------------
| Registered next to the other loaders in bootstrap/app.php:
|     \Illuminate\Support\Facades\Route::middleware('web')->group(base_path('routes/tickets.php'));
| Each delivery item ships its own partial in routes/tickets/, so the items can be applied in any order.
| Paths avoid the "/tickets/{ticket}" shape on purpose: web.php registers it first and would swallow them.
*/

foreach (glob(__DIR__.'/tickets/*.php') ?: [] as $partial) {
    require $partial;
}
