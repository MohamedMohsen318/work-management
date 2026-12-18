<?php

declare(strict_types=1);

use App\Http\Controllers\Tech\Tickets\TicketWorkloadController;
use Illuminate\Support\Facades\Route;

// Item 3: ticket workload table (with the open-tickets and health cards).
Route::get('/ticket-workload', TicketWorkloadController::class)->name('tickets.workload');
