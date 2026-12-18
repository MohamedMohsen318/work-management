<?php

declare(strict_types=1);

use App\Http\Controllers\Operations\Work\TaskWorkloadController;
use Illuminate\Support\Facades\Route;

// Item 5: task workload table (with the backlog and health cards).
Route::get('/task-workload', TaskWorkloadController::class)->name('tasks.workload');
