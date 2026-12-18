<?php

declare(strict_types=1);

use App\Http\Controllers\ComponentsGalleryController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:owner'])
       ->prefix('components')
       ->name('components.')
       ->group(function (): void {
           Route::get('/', ComponentsGalleryController::class)->name('index');
       });
