<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\UserRole;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may see a task, and how that rule is applied to a URL and to every list, counter and lookup. */
trait TaskVisibility
{
    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /**
     * A task outside the signed-in person's scope does not exist for them: route binding answers 404 (not 403),
     * before any policy or form request runs.
     *
     * Laravel's binding hook has no user parameter, so the person comes from the request being routed (the same
     * resolver as $request->user()), not from the Auth facade; all the scoping lives in resolveBindingFor().
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->resolveBindingFor(request()->user(), $value, $field);
    }

    /**
     * Route binding for a known person. Without one (console, jobs) nothing is filtered, as before.
     *
     * @param  mixed  $value
     */
    public function resolveBindingFor(?User $viewer, $value, ?string $field = null): ?Model
    {
        $query = $this->resolveRouteBindingQuery($this, $value, $field);

        if ($viewer instanceof User) {
            $query->visibleTo($viewer);
        }

        return $query->first();
    }

    /**
     * The tasks a person owns: the ones they created or are assigned to. SQL form of isOwnedBy(); the two are the
     * same rule and are tested against each other.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user): void {
            $q->where('tasks.created_by', $user->id)
                ->orWhereHas('assignees', fn (Builder $a) => $a->where('users.id', $user->id));
        });
    }

    /**
     * Created by $user or assigned to $user. Costs no query when the creator matches or when `assignees` is already
     * loaded (eager-load it before checking many tasks); otherwise one EXISTS query per call.
     */
    public function isOwnedBy(User $user): bool
    {
        if ((int) $this->created_by === (int) $user->getKey()) {
            return true;
        }

        return $this->relationLoaded('assignees')
            ? $this->assignees->contains($user)
            : $this->assignees()->whereKey($user->getKey())->exists();
    }

    /**
     * The scope rule of paper 3.2.1, used by EVERY list, counter and lookup: the owner sees everything; every other
     * role sees the tasks of their own team, the ones they created or are assigned to, and the tasks of a ticket their
     * team still holds open work on (the stranded read-only window of 4.7).
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->role === UserRole::Owner) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user): void {
            $q->ownedBy($user);

            if ($user->team_id !== null) {
                $q->orWhere('tasks.team_id', $user->team_id)
                    ->orWhereHas('ticket', fn (Builder $t) => $t->where('tickets.team_id', $user->team_id));
            }
        });
    }

    /** Same rule as scopeVisibleTo for one loaded task (TaskPolicy::view). */
    public function canBeSeenBy(User $user): bool
    {
        if ($user->role === UserRole::Owner) {
            return true;
        }

        if ($this->isOwnedBy($user)) {
            return true;
        }

        if ($user->team_id === null) {
            return false;
        }

        if ((int) $this->team_id === (int) $user->team_id) {
            return true;
        }

        return $this->ticket !== null && (int) $this->ticket->team_id === (int) $user->team_id;
    }
}
