<?php

namespace App\Models\Traits;

use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Who may see a task, and how that rule is applied to a URL and to every list, counter and lookup. */
trait TaskVisibility
{
    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /**
     * A task outside the signed-in person's scope does not exist for them: route binding answers 404 (not 403),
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
     * The visibility rule of tasks (docs/qa/permission-target.md, T-01/T-02), used by EVERY list, counter and lookup:
     * admins and project managers see everything; a member sees the tasks of their team plus the ones they created
     * or are assigned to (tasks have no followers); a client (stakeholder) sees no task at all.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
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
            $q->where('tasks.created_by', $user->id)
                ->orWhereHas('assignees', fn (Builder $a) => $a->where('users.id', $user->id));

            if ($user->team_id !== null) {
                $q->orWhere('tasks.team_id', $user->team_id);
            }
        });
    }

    /** Same rule as scopeVisibleTo for one loaded task (TaskPolicy::view). */
    public function canBeSeenBy(User $user): bool
    {
        if ($user->canManageProjects()) {
            return true;
        }

        if (! $user->role->canWork()) {
            return false;
        }

        return ($user->team_id !== null && $this->team_id === $user->team_id)
            || $this->created_by === $user->id
            || $this->assignees()->whereKey($user->id)->exists();
    }
}
