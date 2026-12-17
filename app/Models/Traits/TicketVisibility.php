<?php

declare(strict_types=1);

namespace App\Models\Traits;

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
     * The visibility rule of tickets (docs/qa/permission-target.md, T-01/T-02), used by EVERY list, counter and lookup:
     * admins and project managers see everything; a member sees the tickets of their team plus the ones they created,
     * are assigned to or follow (a follower from another team keeps the access); a client (stakeholder) sees only the
     * tickets they follow. A draft is a separate rule (TicketPolicy): it stays inside the scope but belongs to its creator.
     *
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->canManageProjects()) {
            return $query;
        }

        if (! $user->role->canWork()) {
            return $query->whereHas('followers', fn (Builder $f) => $f->where('users.id', $user->getKey()));
        }

        return $query->where(function (Builder $q) use ($user): void {
            $q->where('tickets.created_by', $user->getKey())
                ->orWhereHas('assignees', fn (Builder $a) => $a->where('users.id', $user->getKey()))
                ->orWhereHas('followers', fn (Builder $f) => $f->where('users.id', $user->getKey()));

            if ($user->team_id !== null) {
                $q->orWhere('tickets.team_id', $user->team_id);
            }
        });
    }

    /** Same rule as scopeVisibleTo for one loaded ticket (TicketPolicy::view). */
    public function canBeSeenBy(User $user): bool
    {
        if ($user->canManageProjects()) {
            return true;
        }

        $follows = $this->followers()->whereKey($user->getKey())->exists();

        if (! $user->role->canWork()) {
            return $follows;
        }

        return ($user->team_id !== null && (int) $this->team_id === (int) $user->team_id)
            || (int) $this->created_by === (int) $user->getKey()
            || $follows
            || $this->assignees()->whereKey($user->getKey())->exists();
    }
}
