<?php

declare(strict_types=1);

namespace App\Models\Relations;

use App\Models\SprintActivity;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Support\Timeline;
use App\Support\TimelineEntry;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

trait SprintRelations
{
    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<SprintActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(SprintActivity::class)->latest('created_at')->latest('id');
    }

    /**
     * The sprint's activity feed, newest first.
     *
     * @return Collection<int, TimelineEntry>
     */
    public function timeline(int $limit = 8): Collection
    {
        return app(Timeline::class)->forSprint($this, $limit);
    }
}
