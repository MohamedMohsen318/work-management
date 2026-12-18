<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Sprint;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class ModelServiceProvider extends ServiceProvider
{
    public function boot(): void
    {

        Relation::enforceMorphMap([
            'ticket' => Ticket::class,
            'task' => Task::class,
            'sprint' => Sprint::class,
            'user' => User::class,
        ]);

        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());
    }
}
