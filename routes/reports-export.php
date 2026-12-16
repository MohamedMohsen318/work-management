<?php

declare(strict_types=1);

use App\Http\Controllers\ReportExportController;
use Illuminate\Support\Facades\Route;

// Report file exports; loaded from bootstrap/app.php inside the "web" group.
Route::middleware('auth')->prefix('reports')->name('reports.')->group(function (): void {
    Route::get('/tickets/export/{format}', [ReportExportController::class, 'tickets'])
        ->where('format', 'pdf|xlsx')
        ->name('tickets.export.file');

    Route::get('/achievement/{user}/{format}', [ReportExportController::class, 'achievement'])
        ->where('format', 'pdf|xlsx')
        ->name('achievement.export');
});
