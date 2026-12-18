<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Components\RichEditor;
use App\Http\Components\Tasks\BacklogCard;
use App\Http\Components\Tasks\HealthCard as TaskHealthCard;
use App\Http\Components\Tickets\HealthCard as TicketHealthCard;
use App\Http\Components\Tickets\OpenCard;
use App\Http\ViewComposers\NavigationComposer;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/** Pagination view and view composers. */
class PresentationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.mmg');
        View::composer('layouts.app', NavigationComposer::class);

        Blade::component(RichEditor::class, 'rich-editor');
        Blade::component(BacklogCard::class, 'tasks.backlog-card');
        Blade::component(TaskHealthCard::class, 'tasks.health-card');
        Blade::component(TicketHealthCard::class, 'tickets.health-card');
        Blade::component(OpenCard::class, 'tickets.open-card');
    }
}
