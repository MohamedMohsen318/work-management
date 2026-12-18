<?php

declare(strict_types=1);

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\EmployeeWorkController;
use App\Http\Controllers\LinkController;
use App\Http\Controllers\Operations\Work\BacklogController;
use App\Http\Controllers\Operations\Work\ChecklistController;
use App\Http\Controllers\Operations\Work\StalledTaskController;
use App\Http\Controllers\Operations\Work\TaskCommentController;
use App\Http\Controllers\Operations\Work\TaskController;
use App\Http\Controllers\Operations\Work\TaskWorkloadController;
use App\Http\Controllers\SprintController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::resource('tasks', TaskController::class)->only(['index', 'create', 'store', 'show', 'update', 'destroy']);
    Route::prefix('tasks/{task}')->name('tasks.')->group(function (): void {
        Route::post('/complete', [TaskController::class, 'complete'])->name('complete');
        Route::post('/reminders', [TaskController::class, 'remind'])->name('reminders.store');
        Route::post('/comments', [TaskCommentController::class, 'store'])->name('comments.store');
        Route::post('/checklist', [ChecklistController::class, 'store'])->name('checklist.store');
        Route::post('/attachments', [AttachmentController::class, 'storeForTask'])->name('attachments.store');
        Route::post('/links', [LinkController::class, 'storeForTask'])->name('links.store');
    });
    Route::patch('/checklist/{item}', [ChecklistController::class, 'update'])->name('checklist.update');
    Route::delete('/checklist/{item}', [ChecklistController::class, 'destroy'])->name('checklist.destroy');

    Route::get('/backlog', [BacklogController::class, 'index'])->name('backlog.index');
    Route::post('/backlog/move', [BacklogController::class, 'move'])->name('backlog.move');
    Route::get('/task-workload', TaskWorkloadController::class)->name('tasks.workload');
    Route::get('/stalled-tasks', [StalledTaskController::class, 'index'])->name('tasks.stalled.index');
    Route::post('/stalled-tasks/{task}/move', [StalledTaskController::class, 'move'])->name('tasks.stalled.move');

    Route::resource('sprints', SprintController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::prefix('sprints/{sprint}')->name('sprints.')->group(function (): void {
        Route::post('/activate', [SprintController::class, 'activate'])->name('activate');
        Route::post('/complete', [SprintController::class, 'complete'])->name('complete');
        Route::post('/cancel', [SprintController::class, 'cancel'])->name('cancel');
    });

    Route::get('/employees/{user}/work', [EmployeeWorkController::class, 'show'])->name('employees.work');
});
