<?php

declare(strict_types=1);

use App\Http\Controllers\ComponentsGalleryController;
use Illuminate\Support\Facades\Route;

/*
 | Components gallery (admin only).
 |
 | Loaded from bootstrap/app.php, which already applies the "web" middleware group to it
 | (see docs/handoff/components.md for the one-line change). This file adds only the guards:
 | a signed-in user whose role is admin; anyone else gets a redirect to login or a 403.
 */
Route::middleware(['auth', 'role:owner'])
    ->prefix('components')
    ->name('components.')
    ->group(function (): void {
        Route::get('/', ComponentsGalleryController::class)->name('index');
    });
