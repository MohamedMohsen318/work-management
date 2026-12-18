<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\CompanyController;
use Illuminate\Support\Facades\Route;

// Loaded by routes/tickets.php behind auth.
Route::resource('companies', CompanyController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
Route::patch('/companies/{company}/status', [CompanyController::class, 'changeStatus'])->name('companies.status');
Route::post('/companies/{company}/merge', [CompanyController::class, 'merge'])->name('companies.merge');
