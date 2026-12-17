<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Who may see a ticket, and how that rule is applied to a URL and to every list, counter and lookup. */
trait TicketVisibility
{
    /**
     * A ticket outside the signed-in person's scope does not exist for them: route binding answers 404 (not 403),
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
     * The one scope rule of paper 3.2.1, used by EVERY list, counter and lookup: the owner sees everything; every
     * other role sees the tickets of their own team, the ones they are assigned to, the ones they follow, the ones
     * they created (which is what keeps a draft its creator's), and the tickets their team still holds an open task
     * on after a handoff (paper 4.7). Visibility never depends on the action being attempted.
     *
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->role === UserRole::Owner) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user): void {
            $q->where('tickets.created_by', $user->getKey())
                ->orWhereHas('assignees', fn (Builder $a) => $a->where('users.id', $user->getKey()))
                ->orWhereHas('followers', fn (Builder $f) => $f->where('users.id', $user->getKey()));

            if ($user->team_id !== null) {
                $q->orWhere('tickets.team_id', $user->team_id)
                    // The stranded window: a team still working a task on a ticket the other team owns reads it.
                    ->orWhereHas('tasks', fn (Builder $t) => $t
                        ->where('tasks.team_id', $user->team_id)
                        ->whereIn('tasks.status', TaskStatus::valuesOf(TaskStatus::countsAsOpen())));
            }
        });
    }

    /** Same rule as scopeVisibleTo for one loaded ticket (TicketPolicy::view). */
    public function canBeSeenBy(User $user): bool
    {
        if ($user->role === UserRole::Owner) {
            return true;
        }

        $mine = (int) $this->created_by === (int) $user->getKey();

        if ($mine) {
            return true;
        }

        if ($this->assignees()->whereKey($user->getKey())->exists()) {
            return true;
        }

        if ($this->followers()->whereKey($user->getKey())->exists()) {
            return true;
        }

        if ($user->team_id !== null) {
            if ((int) $this->team_id === (int) $user->team_id) {
                return true;
            }

            return $this->tasks()
                ->where('tasks.team_id', $user->team_id)
                ->whereIn('tasks.status', TaskStatus::valuesOf(TaskStatus::countsAsOpen()))
                ->exists();
        }

        return false;
    }
}
