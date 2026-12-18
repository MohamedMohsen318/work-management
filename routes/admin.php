<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ComponentsGalleryController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportExportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:owner'])->group(function (): void {
    Route::prefix('users')->name('users.')->group(function (): void {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::patch('/{user}', [UserController::class, 'update'])->name('update');
    });

    Route::prefix('components')->name('components.')->group(function (): void {
        Route::get('/', ComponentsGalleryController::class)->name('index');
    });
});

Route::middleware('auth')->prefix('reports')->name('reports.')->group(function (): void {
    Route::get('/tickets', [ReportController::class, 'tickets'])->name('tickets');
    Route::get('/tickets/export', [ReportController::class, 'exportTickets'])->name('tickets.export');
    Route::get('/tasks', [ReportController::class, 'tasks'])->name('tasks');
    Route::get('/sprints', [ReportController::class, 'sprints'])->name('sprints');
    Route::get('/companies', [ReportController::class, 'companies'])->name('companies');
    Route::get('/recurrences', [ReportController::class, 'recurrences'])->name('recurrences');
    Route::get('/systems', [ReportController::class, 'systems'])->name('systems');
    Route::get('/handoffs', [ReportController::class, 'handoffs'])->name('handoffs');
    Route::get('/tickets/export/{format}', [ReportExportController::class, 'tickets'])->name('tickets.export.format');
    Route::get('/tickets/export/{format}', [ReportExportController::class, 'tickets'])
        ->where('format', 'pdf|xlsx')
        ->name('tickets.export.file');
    Route::get('/achievement/{user}/{format}', [ReportExportController::class, 'achievement'])
        ->where('format', 'pdf|xlsx')
        ->name('achievement.export');
});

Route::middleware('auth')->group(function (): void {
    Route::resource('companies', CompanyController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
    Route::patch('/companies/{company}/status', [CompanyController::class, 'changeStatus'])->name('companies.status');
    Route::post('/companies/{company}/merge', [CompanyController::class, 'merge'])->name('companies.merge');
});
