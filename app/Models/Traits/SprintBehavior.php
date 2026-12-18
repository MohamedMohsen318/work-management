<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\Sprint;
use App\Services\Activity\Timeline;
use App\Services\Activity\TimelineEntry;
use Illuminate\Support\Collection;

trait SprintBehavior
{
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
