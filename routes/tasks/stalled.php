<?php

declare(strict_types=1);

use App\Http\Controllers\StalledTaskController;
use Illuminate\Support\Facades\Route;

// Item 6: stalled tasks (blocked inside a sprint) - list + move to another sprint / back to the backlog.
Route::middleware('auth')->group(function (): void {
    Route::get('/stalled-tasks', [StalledTaskController::class, 'index'])->name('tasks.stalled.index');
    Route::post('/stalled-tasks/{task}/move', [StalledTaskController::class, 'move'])->name('tasks.stalled.move');
});
