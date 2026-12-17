<?php

declare(strict_types=1);

use App\Http\Controllers\IssueClusterController;
use Illuminate\Support\Facades\Route;

// Loaded by routes/tickets.php behind auth. Recurrence clusters (paper 4.8.2).
Route::get('/clusters', [IssueClusterController::class, 'index'])->name('clusters.index');
Route::get('/clusters/create', [IssueClusterController::class, 'create'])->name('clusters.create');
Route::post('/clusters', [IssueClusterController::class, 'store'])->name('clusters.store');
Route::get('/clusters/{cluster}', [IssueClusterController::class, 'show'])->name('clusters.show');
Route::get('/clusters/{cluster}/edit', [IssueClusterController::class, 'edit'])->name('clusters.edit');
Route::patch('/clusters/{cluster}', [IssueClusterController::class, 'update'])->name('clusters.update');
Route::post('/clusters/{cluster}/close', [IssueClusterController::class, 'close'])->name('clusters.close');
Route::post('/clusters/{cluster}/tickets', [IssueClusterController::class, 'attach'])->name('clusters.attach');
Route::delete('/clusters/{cluster}/tickets/{ticket}', [IssueClusterController::class, 'detach'])->name('clusters.detach');
