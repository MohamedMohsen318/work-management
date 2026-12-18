<?php

declare(strict_types=1);

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\LinkController;
use App\Http\Controllers\Tech\Tickets\IssueClusterController;
use App\Http\Controllers\Tech\Tickets\TicketCommentController;
use App\Http\Controllers\Tech\Tickets\TicketController;
use App\Http\Controllers\Tech\Tickets\TicketResolutionController;
use App\Http\Controllers\Tech\Tickets\TicketShareController;
use App\Http\Controllers\Tech\Tickets\TicketStatusController;
use App\Http\Controllers\Tech\Tickets\TicketWorkloadController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::resource('tickets', TicketController::class)->only(['index', 'create', 'store', 'show', 'update', 'destroy']);
    Route::prefix('tickets/{ticket}')->name('tickets.')->group(function (): void {
        Route::patch('/status', [TicketStatusController::class, 'update'])->name('status');
        Route::post('/resolve', [TicketResolutionController::class, 'store'])->name('resolve');
        Route::post('/share', [TicketShareController::class, 'store'])->name('share');
        Route::delete('/share', [TicketShareController::class, 'destroy'])->name('unshare');
        Route::post('/follow', [TicketController::class, 'follow'])->name('follow');
        Route::delete('/follow', [TicketController::class, 'unfollow'])->name('unfollow');
        Route::post('/comments', [TicketCommentController::class, 'store'])->name('comments.store');
        Route::post('/reminders', [TicketController::class, 'remind'])->name('reminders.store');
        Route::post('/attachments', [AttachmentController::class, 'storeForTicket'])->name('attachments.store');
        Route::post('/links', [LinkController::class, 'storeForTicket'])->name('links.store');
    });

    Route::get('/clusters', [IssueClusterController::class, 'index'])->name('clusters.index');
    Route::get('/clusters/create', [IssueClusterController::class, 'create'])->name('clusters.create');
    Route::post('/clusters', [IssueClusterController::class, 'store'])->name('clusters.store');
    Route::get('/clusters/{cluster}', [IssueClusterController::class, 'show'])->name('clusters.show');
    Route::get('/clusters/{cluster}/edit', [IssueClusterController::class, 'edit'])->name('clusters.edit');
    Route::patch('/clusters/{cluster}', [IssueClusterController::class, 'update'])->name('clusters.update');
    Route::post('/clusters/{cluster}/close', [IssueClusterController::class, 'close'])->name('clusters.close');
    Route::post('/clusters/{cluster}/tickets', [IssueClusterController::class, 'attach'])->name('clusters.attach');
    Route::delete('/clusters/{cluster}/tickets/{ticket}', [IssueClusterController::class, 'detach'])->name('clusters.detach');

    Route::get('/ticket-workload', TicketWorkloadController::class)->name('tickets.workload');
});
