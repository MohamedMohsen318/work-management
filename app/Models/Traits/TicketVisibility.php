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
            return $this->tasks()->where('tasks.team_id', $user->team_id)->whereIn('tasks.status', TaskStatus::valuesOf(TaskStatus::countsAsOpen()))->exists();
        }
        return false;
    }
}