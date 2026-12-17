<?php

declare(strict_types=1);

namespace App\Models\Traits;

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
     * The visibility rule of sprints (docs/qa/permission-target.md, T-01/T-02), used by every list, counter and lookup:
     * admins and project managers see everything; a member sees the sprints of their team plus the ones they
     * created (sprints have no assignees or followers); a client (stakeholder) sees no sprint at all.
     *
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->canManageProjects()) {
            return $query;
        }

        if (! $user->role->canWork()) {
            return $query->whereRaw('1 = 0');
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
        if ($user->canManageProjects()) {
            return true;
        }

        if (! $user->role->canWork()) {
            return false;
        }

        return ($user->team_id !== null && (int) $this->team_id === (int) $user->team_id) || (int) $this->created_by === (int) $user->id;
    }
}
