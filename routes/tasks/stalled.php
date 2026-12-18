<?php

declare(strict_types=1);

use App\Http\Controllers\Operations\Work\StalledTaskController;
use Illuminate\Support\Facades\Route;

// Item 6: stalled tasks (blocked inside a sprint) - list + move to another sprint / back to the backlog.
Route::get('/stalled-tasks', [StalledTaskController::class, 'index'])->name('tasks.stalled.index');
Route::post('/stalled-tasks/{task}/move', [StalledTaskController::class, 'move'])->name('tasks.stalled.move');
