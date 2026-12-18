<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\TaskComment;
use App\Models\TicketComment;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::bind('comment', fn (string $value): TicketComment|TaskComment => TicketComment::query()->find($value)
            ?? TaskComment::query()->find($value)
            ?? abort(404));
    }
}
