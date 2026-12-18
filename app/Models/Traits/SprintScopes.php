<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\SprintStatus;
use App\Enums\UserRole;
use App\Models\Sprint;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** The queries every sprint list is built from: the active sprint, the ones still taking tasks and the filter bar. */
trait SprintScopes
{
    /**
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', SprintStatus::Active->value);
    }

    /**
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeAcceptingTasks(Builder $query): Builder
    {
        return $query->whereIn('status', [SprintStatus::Planned->value, SprintStatus::Active->value]);
    }

    /**
     * @param  Builder<Sprint>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Sprint>
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query->when($filters['q'] ?? null, fn (Builder $q, string $t) => $q->where(fn (Builder $i) => $i->where('name', 'like', "%{$t}%")->orWhereHas('team', fn (Builder $tm) => $tm->where('name', 'like', "%{$t}%"))))->when($filters['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))->when($filters['team_id'] ?? null, fn (Builder $q, $v) => $q->where('team_id', $v));
    }

    /**
     * The scope rule: the owner sees everything; every other role sees the sprints of their own team
     * and the ones they created (sprints have no assignees or followers).
     *
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->role === UserRole::Owner) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user): void {
            $q->where('sprints.created_by', $user->id);
            if ($user->team_id !== null) {
                $q->orWhere('sprints.team_id', $user->team_id);
            }
        });
    }
}
