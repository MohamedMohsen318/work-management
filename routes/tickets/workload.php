<?php

declare(strict_types=1);

use App\Http\Controllers\Tech\Tickets\TicketWorkloadController;
use Illuminate\Support\Facades\Route;

Route::get('/ticket-workload', TicketWorkloadController::class)->name('tickets.workload');
