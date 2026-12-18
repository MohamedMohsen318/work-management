<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    foreach (glob(__DIR__.'/tasks/*.php') ?: [] as $partial) {
        require $partial;
    }
});
