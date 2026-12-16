<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Comment;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

/** Eloquent strict mode and the morph map. */
class ModelServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Stable, readable values in the polymorphic *_type columns instead of FQCNs.
        Relation::enforceMorphMap([
            'ticket' => Ticket::class,
            'task' => Task::class,
            'sprint' => Sprint::class,
            'comment' => Comment::class,
            'user' => User::class,
        ]);

        // Developer safety nets (disabled in production): typos in attribute names fail loudly.
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());
    }
}
