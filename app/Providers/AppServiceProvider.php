<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\TaskComment;
use App\Models\TicketComment;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Container bindings that have no better home. Boot logic lives in the focused providers listed in bootstrap/providers.php.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * The shared comment routes ({comment}) name a row in one of the two comment tables, and the phase keeps their
     * route names, so the binding looks in both. An id in neither table answers 404 from here, which is the same
     * answer route model binding gives for a ticket outside the person's scope.
     */
    public function boot(): void
    {
        Route::bind('comment', fn (string $value): TicketComment|TaskComment => TicketComment::query()->find($value)
            ?? TaskComment::query()->find($value)
            ?? abort(404));
    }
}
