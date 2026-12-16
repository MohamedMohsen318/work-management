<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\ClientAccountController;
use Illuminate\Support\Facades\Route;

// registered in bootstrap/app.php by the project owner, inside the web group; the role middleware is the only gate
Route::middleware(['auth', 'role:admin'])->prefix('admin/clients')->name('admin.clients.')->group(function () {
    Route::get('/create', [ClientAccountController::class, 'create'])->name('create');
    Route::post('/', [ClientAccountController::class, 'store'])->name('store');
});
