<?php

declare(strict_types=1);

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\EmployeeWorkController;
use App\Http\Controllers\LinkController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Operations\Work\BacklogController;
use App\Http\Controllers\Operations\Work\ChecklistController;
use App\Http\Controllers\Operations\Work\TaskCommentController;
use App\Http\Controllers\Operations\Work\TaskController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SprintController;
use App\Http\Controllers\Tech\Tickets\PublicTicketController;
use App\Http\Controllers\Tech\Tickets\TicketCommentController;
use App\Http\Controllers\Tech\Tickets\TicketController;
use App\Http\Controllers\Tech\Tickets\TicketResolutionController;
use App\Http\Controllers\Tech\Tickets\TicketShareController;
use App\Http\Controllers\Tech\Tickets\TicketStatusController;
use Illuminate\Support\Facades\Route;

Route::post('/locale/{locale}', [LocaleController::class, 'update'])->name('locale.update');

Route::get('/s/{token}', PublicTicketController::class)
                                                                                                                 ->where('token', '[A-Za-z0-9]{48}')
                                                                                                                 ->middleware('throttle:30,1')
                                                                                                                 ->name('public-ticket');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])->name('password.email');
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'store'])->name('password.update');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', OverviewController::class)->name('overview');

    Route::get('/search', SearchController::class)->name('search');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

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

    Route::resource('tasks', TaskController::class)->only(['index', 'create', 'store', 'show', 'update', 'destroy']);
    Route::prefix('tasks/{task}')->name('tasks.')->group(function (): void {
        Route::post('/complete', [TaskController::class, 'complete'])->name('complete');
        Route::post('/reminders', [TaskController::class, 'remind'])->name('reminders.store');
        Route::post('/comments', [TaskCommentController::class, 'store'])->name('comments.store');
        Route::post('/checklist', [ChecklistController::class, 'store'])->name('checklist.store');
        Route::post('/attachments', [AttachmentController::class, 'storeForTask'])->name('attachments.store');
        Route::post('/links', [LinkController::class, 'storeForTask'])->name('links.store');
    });
    Route::patch('/checklist/{item}', [ChecklistController::class, 'update'])->name('checklist.update');
    Route::delete('/checklist/{item}', [ChecklistController::class, 'destroy'])->name('checklist.destroy');

    Route::patch('/comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
    Route::patch('/comments/{comment}/visibility', [CommentController::class, 'visibility'])->name('comments.visibility');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.download');
    Route::delete('/attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');
    Route::delete('/links/{link}', [LinkController::class, 'destroy'])->name('links.destroy');

    Route::get('/backlog', [BacklogController::class, 'index'])->name('backlog.index');
    Route::post('/backlog/move', [BacklogController::class, 'move'])->name('backlog.move');

    Route::resource('sprints', SprintController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::prefix('sprints/{sprint}')->name('sprints.')->group(function (): void {
        Route::post('/activate', [SprintController::class, 'activate'])->name('activate');
        Route::post('/complete', [SprintController::class, 'complete'])->name('complete');
        Route::post('/cancel', [SprintController::class, 'cancel'])->name('cancel');
    });

    Route::prefix('reports')->name('reports.')->group(function (): void {
        Route::get('/tickets', [ReportController::class, 'tickets'])->name('tickets');
        Route::get('/tickets/export', [ReportController::class, 'exportTickets'])->name('tickets.export');
        Route::get('/tasks', [ReportController::class, 'tasks'])->name('tasks');
        Route::get('/sprints', [ReportController::class, 'sprints'])->name('sprints');

        Route::get('/companies', [ReportController::class, 'companies'])->name('companies');
        Route::get('/recurrences', [ReportController::class, 'recurrences'])->name('recurrences');
        Route::get('/systems', [ReportController::class, 'systems'])->name('systems');
        Route::get('/handoffs', [ReportController::class, 'handoffs'])->name('handoffs');
    });

    Route::get('/employees/{user}/work', [EmployeeWorkController::class, 'show'])->name('employees.work');
    Route::get('/activity', [ActivityLogController::class, 'index'])->name('activity.index');

    Route::prefix('notifications')->name('notifications.')->group(function (): void {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('/read-all', [NotificationController::class, 'readAll'])->name('read-all');
        Route::get('/{notification}', [NotificationController::class, 'show'])->name('show');
        Route::post('/{notification}/read', [NotificationController::class, 'read'])->name('read');
    });

    Route::middleware('role:owner')->prefix('users')->name('users.')->group(function (): void {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::patch('/{user}', [UserController::class, 'update'])->name('update');
    });
});
