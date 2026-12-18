<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

trait TaskVisibility
{
    public function getRouteKeyName(): string
    {
        return 'reference';
    }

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

    public function isOwnedBy(User $user): bool
    {
        if ((int) $this->created_by === (int) $user->getKey()) {
            return true;
        }

        return $this->relationLoaded('assignees') ? $this->assignees->contains($user) : $this->assignees()->whereKey($user->getKey())->exists();
    }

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
