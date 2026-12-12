<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Category;
use App\Models\Sprint;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;

/** Reference data used by forms and filter bars. */
class LookupService
{
    /** @return Collection<int, Team> */
    public function teams(): Collection
    {
        return Team::query()->orderBy('name')->get();
    }

    /** @return Collection<int, Category> */
    public function categories(): Collection
    {
        return Category::query()->orderBy('name')->get();
    }

    /** @return Collection<int, User> */
    public function users(): Collection
    {
        return User::query()->active()->orderBy('name')->get();
    }

    /** Sprints that can still receive tasks (planned + active) and that $viewer may see. @return Collection<int, Sprint> */
    public function openSprints(User $viewer): Collection
    {
        return Sprint::query()->visibleTo($viewer)->acceptingTasks()->with('team')->orderBy('start_date')->get();
    }
}
