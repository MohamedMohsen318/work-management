<?php

declare(strict_types=1);

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\EmployeeWorkController;
use App\Http\Controllers\ReportExportController;
use Illuminate\Support\Facades\Route;

// Must be loaded inside the "web" middleware group (see docs/handoff/reports.md).
Route::middleware('auth')->prefix('reports')->name('reports.')->group(function (): void {
    Route::get('/tickets/export/{format}', [ReportExportController::class, 'tickets'])
        ->where('format', 'pdf|xlsx')
        ->name('tickets.export.file');

    Route::get('/achievement/{user}/{format}', [ReportExportController::class, 'achievement'])
        ->where('format', 'pdf|xlsx')
        ->name('achievement.export');
});

Route::middleware('auth')->get('/employees/{user}/work', [EmployeeWorkController::class, 'show'])->name('employees.work');

Route::middleware('auth')->get('/activity', [ActivityLogController::class, 'index'])->name('activity.index');
