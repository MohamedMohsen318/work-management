<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\UserRole;
use App\Models\Sprint;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Who may see a sprint, and how that rule is applied to a URL and to every list, counter and lookup. */
trait SprintVisibility
{
    /**
     * A sprint outside the signed-in person's scope does not exist for them: route binding answers 404 (not 403),
     * before any policy or form request runs. Without a signed-in user (console, jobs) nothing is filtered.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $query = $this->resolveRouteBindingQuery($this, $value, $field);
        $user = Auth::user();

        if ($user instanceof User) {
            $query->visibleTo($user);
        }

        return $query->first();
    }

    /**
     * The scope rule of paper 3.2.1: the owner sees everything; every other role sees the sprints of their own team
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

    /** Same rule as scopeVisibleTo for one loaded sprint (SprintPolicy::view). */
    public function canBeSeenBy(User $user): bool
    {
        if ($user->role === UserRole::Owner) {
            return true;
        }

        return ($user->team_id !== null && (int) $this->team_id === (int) $user->team_id)
            || (int) $this->created_by === (int) $user->id;
    }
}
