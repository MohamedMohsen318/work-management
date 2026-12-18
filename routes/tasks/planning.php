<?php

declare(strict_types=1);

use App\Http\Controllers\Operations\Work\TaskWorkloadController;
use Illuminate\Support\Facades\Route;

Route::get('/task-workload', TaskWorkloadController::class)->name('tasks.workload');
