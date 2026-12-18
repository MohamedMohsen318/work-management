<?php

declare(strict_types=1);

use App\Http\Controllers\Operations\Work\StalledTaskController;
use Illuminate\Support\Facades\Route;

Route::get('/stalled-tasks', [StalledTaskController::class, 'index'])->name('tasks.stalled.index');
Route::post('/stalled-tasks/{task}/move', [StalledTaskController::class, 'move'])->name('tasks.stalled.move');
