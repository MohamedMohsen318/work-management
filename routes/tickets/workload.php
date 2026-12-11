<?php

declare(strict_types=1);

use App\Http\Controllers\TicketWorkloadController;
use Illuminate\Support\Facades\Route;

// Item 3: ticket workload table (with the open-tickets and health cards).
Route::middleware('auth')->group(function (): void {
    Route::get('/ticket-workload', TicketWorkloadController::class)->name('tickets.workload');
});
