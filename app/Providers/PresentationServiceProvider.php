<?php

declare(strict_types=1);

namespace App\Providers;

use App\View\Composers\NavigationComposer;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/** Pagination view and view composers. */
class PresentationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.mmg');
        View::composer('layouts.app', NavigationComposer::class);
    }
}
