<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Tasks area routes (loader)
|--------------------------------------------------------------------------
| Registered next to web.php in bootstrap/app.php:
|     web: [__DIR__.'/../routes/web.php', __DIR__.'/../routes/tasks.php'],
| Each delivery item ships its own partial in routes/tasks/, so the items can be applied in any order.
| Paths avoid the "/tasks/{task}" shape on purpose: web.php registers it first and would swallow them.
*/

foreach (glob(__DIR__.'/tasks/*.php') ?: [] as $partial) {
    require $partial;
}

require base_path('routes/tickets.php');